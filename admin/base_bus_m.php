
<?php
    include "include/header.php";
	
	if($_COOKIE['MEMLOGIN_ADMIN_HELLO'] !="")
	{
	} else {
		
        echo "<meta http-equiv='refresh' content='0; url=./login.php'>";
		exit;
	}
    if (!hasMenuAccess($division, $pdx, $sub)) {
    	 $goUrl_1 = "index.php";
		     Misc::jvAlert("권한이 있는 메뉴가 아닙니다. 확인후 사용하세요.!!","");
		 	 echo "<meta http-equiv='refresh' content='0; url=$goUrl_1'>";
			 exit;
    }
	

    if ($mode == "save") {
		  if ($seq_no == "") {
			     $qry1 = "insert into bus_list (bus_team,
																bus_id,
																bus_buy,
																bus_number,
																bus_sname,
																bus_driver,
																bus_manager,
																bus_ezpass,
																bus_vin,
																bus_loan) values ('$bus_team',
																									'$bus_id',
																									'$bus_buy',
																									'$bus_number',
																									'$bus_sname',
																									'$bus_driver',
																									'$bus_manager',
																									'$bus_ezpass',
																									'$bus_vin',
																									'$bus_loan')";

				 $rst1 = $dbConn->query($qry1);
		         
				 $goUrl_1 = "base_bus.php?division=$division&pdx=$pdx&sub=$sub";
			     echo "<meta http-equiv='refresh' content='0; url=$goUrl_1'>";
		  } else {
				 $br_old = $dbConn->query("select bus_id from bus_list where seq_no = '".$dbConn->real_escape_string($seq_no)."'")->fetch_assoc();
				 // 차량아이디를 바꾸면 기간별 요금도 따라간다 (요금은 bus_id 로 찾음) — 둘 다 되거나 둘 다 안 되게 트랜잭션
				 $br_move = $br_old && $br_old['bus_id'] != $bus_id && busRateReady();   // 아래 update bus_list 가 쓰는 $bus_id 와 같은 값
				 if ($br_move) $dbConn->begin_transaction();

			     $qry1 = "update bus_list set bus_team = '$bus_team',
															bus_id = '$bus_id',
															bus_buy = '$bus_buy',
															bus_number = '$bus_number',
															bus_sname = '$bus_sname',
															bus_driver = '$bus_driver',
															bus_manager = '$bus_manager',
															bus_ezpass = '$bus_ezpass',
															bus_vin = '$bus_vin',
															bus_loan = '$bus_loan' where seq_no = '$seq_no'";
				 $rst1 = $dbConn->query($qry1);
				 if ($br_move) {
					 if ($rst1 && $dbConn->query("update bus_rate set bus_id = '".$dbConn->real_escape_string($bus_id)."' where bus_id = '".$dbConn->real_escape_string($br_old['bus_id'])."'")) {
						 $dbConn->commit();
					 } else {
						 $dbConn->rollback();
						 Misc::jvAlert("저장에 실패했습니다. 차량아이디와 기간별 요금은 바뀌지 않았습니다.", "");
					 }
				 }

				 $goUrl_1 = "base_bus.php?division=$division&pdx=$pdx&sub=$sub";
			     echo "<meta http-equiv='refresh' content='0; url=$goUrl_1'>";



		  }

	} 
	$qry1 = "select * from bus_list where seq_no = '$id'";
	$rst1 = $dbConn->query($qry1);
	$v_info = $rst1->fetch_assoc();

	// ── 기간별 요금(bus_rate) — 저장된 차량에서만, 차량정산(car_cal2) RATE·차량비 자동채움에 사용 ──
	// inc_base 가 요청값을 extract 하므로 변수는 br_ 접두사, 입력은 $_POST 로 명시적으로 읽는다 (차량 저장 mode 와 분리)
	$br_on = busRateReady() && $v_info && $v_info['bus_id'] != '' && hasMenuAccess(2, 1, 40);   // 버스등록 메뉴 권한 (요청값 division/pdx/sub 아님)
	if ($br_on) {
		$br_self = "base_bus_m.php?division=".urlencode($division)."&pdx=".urlencode($pdx)."&sub=".urlencode($sub)."&id=".urlencode($v_info['seq_no']);
		$br_prods = array('' => '전체 상품 (기본)');
		$br_rst = $dbConn->query("SELECT p_code, p_name FROM product_master WHERE p_type = '1' ORDER BY p_name");   // 로컬상품만 (상품등록 > 로컬상품 ty=1)
		while ($br_p = $br_rst->fetch_assoc()) $br_prods[$br_p['p_code']] = $br_p['p_name'].' ('.$br_p['p_code'].')';

		$br_mode = isset($_POST['br_mode']) ? $_POST['br_mode'] : '';
		// 다른 사이트에서 보낸 요금 저장·삭제 차단 — Origin(없으면 Referer) 호스트가 이 서버와 같아야 함
		$br_from = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : (isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '');
		if ($br_mode != '' && parse_url($br_from, PHP_URL_HOST).':'.parse_url($br_from, PHP_URL_PORT) !== parse_url('//'.$_SERVER['HTTP_HOST'], PHP_URL_HOST).':'.parse_url('//'.$_SERVER['HTTP_HOST'], PHP_URL_PORT)) {
			exit('잘못된 요청입니다.');   // header.php 가 이미 출력해 상태코드는 못 바꿈
		}
		$br_bus = $dbConn->real_escape_string($v_info['bus_id']);
		if ($br_mode == 'save') {
			$br_seq   = (int)$_POST['br_seq'];
			$br_pcode = trim($_POST['br_pcode']);
			$br_sdate = trim($_POST['br_sdate']);
			$br_edate = trim($_POST['br_edate']);
			$br_rate  = str_replace(',', '', trim($_POST['br_rate']));
			$br_err = '';
			if (!isset($br_prods[$br_pcode])) $br_err = '상품을 선택하세요.';
			else if (date('Y-m-d', strtotime($br_sdate)) !== $br_sdate || date('Y-m-d', strtotime($br_edate)) !== $br_edate) $br_err = '기간을 올바른 날짜로 입력하세요.';
			else if ($br_sdate > $br_edate) $br_err = '시작일이 종료일보다 늦습니다.';
			else if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $br_rate)) $br_err = 'RATE는 0 이상 숫자(소수 2자리까지)로 입력하세요.';

			if ($br_err != '') {
				Misc::jvAlert($br_err, "");
			} else {
				$q_pcode  = $dbConn->real_escape_string($br_pcode);
				$q_season = $dbConn->real_escape_string(trim($_POST['br_season']));
				$q_memo   = $dbConn->real_escape_string(trim($_POST['br_memo']));
				$q_rate   = $br_rate;   // 위 정규식으로 숫자만 확인됨
				$q_user   = $dbConn->real_escape_string($user_dbinfo['userid']);
				if ($br_seq > 0) {
					$br_ok = $dbConn->query("SELECT seq_no FROM bus_rate WHERE seq_no=$br_seq AND bus_id='$br_bus'")->num_rows > 0
						&& $dbConn->query("UPDATE bus_rate SET p_code='$q_pcode', season_name='$q_season', start_date='$br_sdate', end_date='$br_edate',
						rate='$q_rate', memo='$q_memo', userid='$q_user', wdate=now() WHERE seq_no=$br_seq AND bus_id='$br_bus'");
				} else {
					$br_ok = $dbConn->query("INSERT INTO bus_rate (bus_id, p_code, season_name, start_date, end_date, rate, memo, userid, wdate)
						VALUES ('$br_bus', '$q_pcode', '$q_season', '$br_sdate', '$br_edate', '$q_rate', '$q_memo', '$q_user', now())");
				}
				if (!$br_ok) {
					Misc::jvAlert("요금 저장에 실패했습니다.", "");
				} else {
					echo "<meta http-equiv='refresh' content='0; url=$br_self&br_ok=1#busRate'>";   // 주소가 #만 다르면 브라우저가 새로고침하지 않으므로 br_ok 추가
					exit;
				}
			}
		} else if ($br_mode == 'del') {
			$br_seq = (int)$_POST['br_seq'];
			if ($br_seq > 0 && $dbConn->query("DELETE FROM bus_rate WHERE seq_no=$br_seq AND bus_id='$br_bus'") && $dbConn->affected_rows > 0) {
				echo "<meta http-equiv='refresh' content='0; url=$br_self&br_ok=1#busRate'>";
				exit;
			}
			Misc::jvAlert("요금 삭제에 실패했습니다. 이미 지워졌는지 확인하세요.", "");
		}
		$br_list = $dbConn->query("SELECT * FROM bus_rate WHERE bus_id='$br_bus' ORDER BY p_code<>'', p_code, start_date");
	}


?>
     
<div id="contentwrapper">
		<div class="main_content">
			<div id="jCrumbs" class="breadCrumb module">
				<ul>
					<li>
						<a href="/admin"><i class="glyphicon glyphicon-home"></i></a>
					</li>
					<li>
						<a href="#">상품관리</a>
					</li>
					<li>
						<a href="#">상품등록</a>
					</li>
					<li>
						버스등록
					</li>
				</ul>
			</div>
			
		<div class="row">
				<div class="col-sm-12 col-md-12">
					  <form action="<?= $PHP_SELF ?>?division=<?=$division?>&pdx=<?=$pdx?>&sub=<?=$sub?>" enctype="multipart/form-data" name="busfrm" id="busfrm" method="post">
			            <input type=hidden name=mode value="save">
						<input type=hidden name=seq_no value="<?= $id ?>">
						
						
						<table class="table table-striped table-bordered table-condensed">
						    <tbody>
							   
									<tr bgcolor=#f9f9f9 height=28>
										<td width=15% align=center>차량소속</td>
										<td colspan=3 bgcolor=#FFFFFF>&nbsp;<select name=bus_team id=bus_team class="inpubase md">
										<option value="">차량소속선택
										<?= printBaseCode2_without('B01',$v_info['bus_team']); ?></select></td>
									</tr>
									<tr bgcolor=#f9f9f9 height=28>
										<td width=15% align=center>차량아이디/닉네임</td>
										<td width=35% bgcolor=#FFFFFF>&nbsp;<input type=text name="bus_id"  id="bus_id" class="inpubase sm1" value="<?= $v_info['bus_id'] ?>">&nbsp;<input type=text name="bus_sname"  id="bus_sname" class="inpubase sm1" value="<?= $v_info['bus_sname'] ?>"></td>
										<td width=15% align=center>차량구입일자</td>
										<td width=35% bgcolor=#FFFFFF>&nbsp;<input type=text name="bus_buy"  id="bus_buy" class="inpubase sm1" value="<?= $v_info['bus_buy'] ?>"></td>
									</tr>
									<tr bgcolor=#f9f9f9 height=28>
										<td width=15% align=center>차량번호</td>
										<td width=35% bgcolor=#FFFFFF>&nbsp;<input type=text name=bus_number id="bus_number"  class="inpubase md" value="<?= $v_info['bus_number'] ?>"></td>
										<td width=15% align=center>담당운전기사</td>
										<td width=35% bgcolor=#FFFFFF>&nbsp;<input type=text name=bus_driver   class="inpubase md" value="<?= $v_info['bus_driver'] ?>"></td>
									</tr>
									<tr bgcolor=#f9f9f9 height=28>
										<td width=15% align=center>차량담당자</td>
										<td width=35% bgcolor=#FFFFFF>&nbsp;<input type=text name=bus_manager  class="inpubase md" value="<?= $v_info['bus_manager'] ?>"></td>
										<td width=15% align=center>EZ-PASS #</td>
										<td width=35% bgcolor=#FFFFFF>&nbsp;<input type=text name=bus_ezpass   class="inpubase md" value="<?= $v_info['bus_ezpass'] ?>"></td>
									</tr>
									<tr bgcolor=#f9f9f9 height=28>
										<td width=15% align=center>차량등록번호</td>
										<td width=35% bgcolor=#FFFFFF>&nbsp;<input type=text name=bus_vin id="bus_vin"  class="inpubase md" value="<?= $v_info['bus_vin'] ?>"></td>
										<td width=15% align=center>모게지</td>
										<td width=35% bgcolor=#FFFFFF>&nbsp;<input type=text name=bus_loan   class="inpubase sm1" value="<?= $v_info['bus_loan'] ?>"></td>
									</tr>
									
									<tr>
										<td colspan=4 height=35 bgcolor=#FFFFFF class="titletd" style="vertical-align: middle;"><input type="submit" class="submit" value="저장" class="btn btn-primary btn-sm"></td>
									</tr> 
							</tbody>
						</table>
					 </form>

					<?php if ($br_on) { ?>
					<!-- 기간별 요금: 차량정산(car_cal2)에서 행사 상품·출발일 기준으로 RATE·차량비 자동채움 -->
					<a name="busRate"></a>
					<form name="frmRate" id="frmRate" method="post" action="<?=htmlspecialchars($br_self)?>">
						<input type="hidden" name="br_mode" value="save">
						<input type="hidden" name="br_seq" id="br_seq" value="">
						<table class="table table-striped table-bordered table-condensed">
							<tbody>
								<tr>
									<td colspan="2" class="titletd">
										<b>기간별 요금</b>
										<small class="text-muted">&nbsp;차량정산 자동채움에 사용 · RATE는 행사 1회 차량 1대 금액 · 상품 지정 요금이 '전체 상품'보다 우선, 기간이 겹치면 <b>짧은 기간</b> 우선</small>
									</td>
								</tr>
								<tr>
									<td width="15%" class="titletd" style="vertical-align: middle;"><span id="br_title">요금등록</span></td>
									<td bgcolor="#FFFFFF">
										<div class="row">
											<div class="col-sm-3">
												<select class="form-control input-sm" name="br_pcode" id="br_pcode">
													<?php foreach ($br_prods as $br_k => $br_v) { ?>
													<option value="<?=htmlspecialchars($br_k)?>"><?=htmlspecialchars($br_v)?></option>
													<?php } ?>
												</select>
											</div>
											<div class="col-sm-4">
												<div class="input-group input-group-sm">
													<input type="date" class="form-control" name="br_sdate" id="br_sdate">
													<span class="input-group-addon">~</span>
													<input type="date" class="form-control" name="br_edate" id="br_edate">
												</div>
											</div>
											<div class="col-sm-1">
												<input type="text" class="form-control input-sm" name="br_season" id="br_season" placeholder="시즌명">
											</div>
											<div class="col-sm-2">
												<div class="input-group input-group-sm">
													<span class="input-group-addon">RATE</span>
													<input type="text" class="form-control" name="br_rate" id="br_rate">
												</div>
											</div>
											<div class="col-sm-1">
												<input type="text" class="form-control input-sm" name="br_memo" id="br_memo" placeholder="메모">
											</div>
											<div class="col-sm-1">
												<button type="submit" class="btn btn-primary btn-sm">저장</button>
												<button type="button" class="btn btn-default btn-sm js-brReset hidden">취소</button>
											</div>
										</div>
									</td>
								</tr>
							</tbody>
						</table>
					</form>

					<table id="rateTable" class="table table-bordered table-condensed table-hover">
						<thead>
							<tr class="info">
								<th>상품<h6>Product</h6></th>
								<th>시즌<h6>Season</h6></th>
								<th>시작일<h6>From</h6></th>
								<th>종료일<h6>To</h6></th>
								<th class="text-right">RATE<h6>Rate</h6></th>
								<th>메모<h6>Memo</h6></th>
								<th width="90">관리<h6>Action</h6></th>
							</tr>
						</thead>
						<tbody>
						<?php $br_cnt = 0; while ($br_r = $br_list->fetch_assoc()) { $br_cnt++; ?>
							<tr data-seq="<?=$br_r['seq_no']?>" data-pcode="<?=htmlspecialchars($br_r['p_code'])?>"
								data-sdate="<?=$br_r['start_date']?>" data-edate="<?=$br_r['end_date']?>" data-season="<?=htmlspecialchars($br_r['season_name'])?>"
								data-rate="<?=$br_r['rate']?>" data-memo="<?=htmlspecialchars($br_r['memo'])?>">
								<td><?=htmlspecialchars(isset($br_prods[$br_r['p_code']]) ? $br_prods[$br_r['p_code']] : $br_r['p_code'])?></td>
								<td><?=htmlspecialchars($br_r['season_name'])?></td>
								<td><?=$br_r['start_date']?></td>
								<td><?=$br_r['end_date']?></td>
								<td class="text-right"><?=number_format($br_r['rate'], 2)?></td>
								<td><?=htmlspecialchars($br_r['memo'])?></td>
								<td class="text-center">
									<button type="button" class="btn btn-default btn-xs js-brEdit">수정</button>
									<button type="button" class="btn btn-danger btn-xs js-brDel">삭제</button>
								</td>
							</tr>
						<?php } ?>
						<?php if ($br_cnt == 0) { ?>
							<tr><td colspan="7" class="text-center text-muted">등록된 요금이 없습니다. 차량정산에서 RATE를 직접 입력해야 합니다.</td></tr>
						<?php } ?>
						</tbody>
					</table>

					<form name="frmRateDel" id="frmRateDel" method="post" action="<?=htmlspecialchars($br_self)?>">
						<input type="hidden" name="br_mode" value="del">
						<input type="hidden" name="br_seq" id="br_delseq" value="">
					</form>
					<?php } else if (busRateReady()) { ?>
					<p class="text-muted">차량을 먼저 저장하면 기간별 요금을 등록할 수 있습니다.</p>
					<?php } ?>

				</div><!-- -->
		</div>                
		</div>
	  </div>

	</div>

    <?php
		include "include/side_m.php"
	?>
    
    <script>
       $(document).ready(function() {
		   
			$('#bus_buy').datepicker({
				format: "yyyy-mm-dd",
				autoclose: true
			});

			$("#bus_buy").inputmask("9999-99-99",{placeholder:"yyyy-mm-dd"});

			$('.submit').click(function(){
				
				var rtn =validateForm(); 
				return rtn;

			});

			function validateForm(){

				
				var bus_team = $('#bus_team').val();
				var bus_id = $('#bus_id').val();
				var bus_buy = $('#bus_buy').val();
				var bus_number = $('#bus_number').val();
				var bus_vin = $('#bus_vin').val();
				//var email = $('#emailInput').val();
				//var telephone = $('#telInput').val();
				//var message = $('#messageInput').val();

				var inputVal = new Array(bus_team, bus_id,bus_buy,bus_number,bus_vin);

				var inputMessage = new Array("버스회사", "버스고유아이디","차량구입일자","차량번호","차량등록번호");

				 $('.error').hide();

				if(inputVal[0] == ""){
					$('#bus_team').after('<span class="error"> '+inputMessage[0] + ' 를 입력하세요!</span>');
					return false;
				} 
				
				if(inputVal[1] == ""){
					$('#bus_id').after('<span class="error"> ' + inputMessage[1] + ' 를 입력하세요!</span>');
					return false;
				} 

				if(inputVal[2] == ""){
					$('#bus_buy').after('<span class="error"> ' + inputMessage[2] + ' 를 입력하세요!</span>');
					return false;
				} 

                if(inputVal[3] == ""){
					$('#bus_number').after('<span class="error"> ' + inputMessage[3] + ' 를 입력하세요!</span>');
					return false;
				}
				
				if(inputVal[4] == ""){
					$('#bus_vin').after('<span class="error"> ' + inputMessage[4] + ' 를 입력하세요!</span>');
					return false;
				} 

				

					
			}
		 });

		// 기간별 요금 — 상품 검색 / 수정 / 취소 / 삭제 / 입력확인
		$('#br_pcode').chosen({width: '100%', search_contains: true});
		$(document).off('click.brate').on('click.brate', '.js-brEdit', function () {
			var tr = $(this).closest('tr');
			$('#br_seq').val(tr.data('seq'));
			$('#br_pcode').val(String(tr.data('pcode'))).trigger('chosen:updated');
			$('#br_sdate').val(tr.data('sdate'));
			$('#br_edate').val(tr.data('edate'));
			$('#br_season').val(tr.data('season'));
			$('#br_rate').val(tr.data('rate'));
			$('#br_memo').val(tr.data('memo'));
			$('#br_title').text('요금수정');
			$('.js-brReset').removeClass('hidden');
			$('#br_rate').focus();
		});
		$(document).off('click.brateReset').on('click.brateReset', '.js-brReset', function () {
			$('#frmRate')[0].reset();
			$('#br_pcode').trigger('chosen:updated');
			$('#br_seq').val('');
			$('#br_title').text('요금등록');
			$(this).addClass('hidden');
		});
		$(document).off('click.brateDel').on('click.brateDel', '.js-brDel', function () {
			if (!confirm('삭제하시겠습니까?')) return;
			$('#br_delseq').val($(this).closest('tr').data('seq'));
			$('#frmRateDel').submit();
		});
		$('#frmRate').on('submit', function () {
			if (!$('#br_sdate').val() || !$('#br_edate').val()) { alert('기간을 입력하세요.'); return false; }
			if ($('#br_sdate').val() > $('#br_edate').val()) { alert('시작일이 종료일보다 늦습니다.'); return false; }
			if ($('#br_rate').val() === '' || isNaN($('#br_rate').val().replace(/,/g, ''))) { alert('RATE를 숫자로 입력하세요.'); return false; }
			return true;
		});
	</script>


    </body>
</html>

      
      