<?php
    // -------------------------------------------------------------------------
    // [중요] 세션 시작 확인 (header.php보다 먼저 실행하여 안전 확보)
    // -------------------------------------------------------------------------
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }

	// '확인 완료' 요청 위조 방지 토큰 (update_check.php 에서 검사).
	// inc_base 의 extract() 가 요청값으로 $_SESSION 을 덮을 수 있어 include 전에 상수로 잡아 두고, include 뒤에 다시 넣는다.
	if (empty($_SESSION['gs_chk_token']) || !is_string($_SESSION['gs_chk_token'])) {
		$_SESSION['gs_chk_token'] = bin2hex(random_bytes(16));
	}
	define('GS_CHK_TOKEN', $_SESSION['gs_chk_token']);
	
	include "include/header.php";
	
	if (!is_array($_SESSION)) $_SESSION = array();
	$_SESSION['gs_chk_token'] = GS_CHK_TOKEN; // 요청값으로 바뀐 토큰이 세션에 저장되지 않게
	// 검색조건에서 '_' 로 시작하는 키(_SESSION 등)는 버린다 — 세션에 저장됐다가 아래 extract() 로 슈퍼글로벌을 덮지 않게
	foreach (array_keys($_POST) as $gsK) if (strpos((string)$gsK, '_') === 0) unset($_POST[$gsK]);

    // -------------------------------------------------------------------------
    // [기능 수정] 검색 조건 유지 로직 (강력한 버전)
    // -------------------------------------------------------------------------
    // 1. 검색 버튼을 눌러서 들어온 경우 (POST 'search')
    if (isset($_POST['mode']) && $_POST['mode'] == 'search') {
        $_SESSION['ses_guide_settle_search'] = $_POST;
    }
    // 2. 상세 페이지에서 저장 후 돌아온 경우 (POST 값 없음, 세션 있음)
    elseif (empty($_POST) && isset($_SESSION['ses_guide_settle_search'])) {
        $_POST = is_array($_SESSION['ses_guide_settle_search']) ? $_SESSION['ses_guide_settle_search'] : array();
        foreach (array_keys($_POST) as $gsK) if (strpos((string)$gsK, '_') === 0) unset($_POST[$gsK]); // 예전에 저장된 값도 거른다
        
        // [핵심] 복구된 $_POST 데이터를 실제 변수($startDate1, $guide_kw 등)로 강제 변환
        // 이렇게 해야 아래쪽의 if($startDate1 == "") 초기화 로직을 건너뛸 수 있습니다.
        extract($_POST); 
    }
	
    // -------------------------------------------------------------------------

	$_SESSION['gs_chk_token'] = GS_CHK_TOKEN; // 세션 처리를 모두 마친 뒤 진짜 토큰으로 한 번 더
	if ($_COOKIE['MEMLOGIN_ADMIN_HELLO'] != "") {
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

    // 날짜 변수가 복구되지 않았을 때만 기본값(최근 7일) 설정
	if ($startDate1 == "") {
		$startDate1 = date("Y-m-d",strtotime("-7days"));
		$endDate1 = date("Y-m-d",strtotime("+1 month"));
	}
		
		// 체크번호 컬럼 (setup_check_no.php 적용 전이면 체크번호 없이 예전 방식 그대로)
		// 확인이 실패하면 예전 화면으로 보인다 — 저장은 update_check.php 가 다시 확인하므로 체크번호 없이 저장되지 않는다
		try {
			$gsCnQ = $dbConn->query("SHOW COLUMNS FROM tour_guide LIKE 'check_no'");
		} catch (Exception $e) {
			$gsCnQ = false;
		}
		$gs_has_cno = $gsCnQ && $gsCnQ->num_rows === 1;

    function printSingle(){

		global $dbConn,$division,$crev,$pdx,$sub,$startDate1,$endDate1,$guideid,$gs_summary,$gs_has_cno;
		$gs_summary = array();
		$gs_seen = array();

        if ($startDate1) {
            $from_w = " AND a.stDate >= '$startDate1' ";
        }
        if ($endDate1) {
            $to_w = " AND a.stDate <= '$endDate1' ";
        }
		// 파라미터
		$view_type       = trim($_POST['view_type'] ?? '');      // 상태용 (선택했을 때만 적용)
		$guide_kw        = trim($_POST['guide_kw'] ?? '');       // 항상 적용 (있으면)
		$settle_code_kw  = trim($_POST['settle_code_kw'] ?? ''); // 항상 적용 (있으면)
		$pname_kw        = trim($_POST['pname_kw'] ?? '');       // 항상 적용 (있으면)
		$check_no_kw     = trim($_POST['check_no_kw'] ?? '');    // 체크번호 (컬럼이 있을 때만)
		$order_by        = trim($_POST['order_by'] ?? 'stDate_desc');

		// 선택적으로 쓰는 날짜들: 출발일자 범위 우선, 없으면 행사일 범위
		$dep_from        = trim($_POST['dep_from'] ?? '');
		$dep_to          = trim($_POST['dep_to'] ?? '');
		$conds = [];

		// 1) 날짜 범위
		if ($dep_from !== '' || $dep_to !== '') {
			if ($dep_from !== '') $conds[] = "a.stDate >= '".$dbConn->real_escape_string($dep_from)."'";
			if ($dep_to   !== '') $conds[] = "a.stDate <= '".$dbConn->real_escape_string($dep_to)."'";
		} else {
			if (!empty($startDate1)) $conds[] = "a.stDate >= '".$dbConn->real_escape_string($startDate1)."'";
			if (!empty($endDate1))   $conds[] = "a.stDate <= '".$dbConn->real_escape_string($endDate1)."'";
		}

		// 2) 상태 필터: view_type을 고른 경우에만 적용
		switch ($view_type) {
		  case 'unchecked':      // 체크 미완료
			// '확인 완료' 체크는 tour_guide 에 저장된다 (update_check.php)
			$conds[] = "(a.check_out IS NULL OR a.check_out <> 'V')";
			break;
		  case 'finance_done':   // 회계확인 완료
			$conds[] = "(gsm.finance_st IS NOT NULL AND gsm.finance_st <> '' AND gsm.finance_date IS NOT NULL)";
			break;
		  case 'report_missing': // 가이드 보고 미제출
			$conds[] = "(gsm.report_st IS NULL OR gsm.report_st = '' OR gsm.report_date IS NULL)";
			break;
		  // 'my_guide'는 굳이 선택 안 해도 guide_kw가 있으면 아래 3)에서 필터됨
		}

		// 3) 키워드 필터: 값이 있으면 항상 적용
		if ($guide_kw !== '') {
		  $kw = $dbConn->real_escape_string($guide_kw);
		  $conds[] = "(a.guide_id LIKE '%{$kw}%' OR ml.kor_name LIKE '%{$kw}%')";
		}
		if ($settle_code_kw !== '') {
		  $kw = $dbConn->real_escape_string($settle_code_kw);
		  $conds[] = "gsm.settle_code LIKE '%{$kw}%'";
		}
		if ($pname_kw !== '') {
		  $kw = $dbConn->real_escape_string($pname_kw);
		  $conds[] = "a.p_name LIKE '%{$kw}%'";
		}

		if ($gs_has_cno && $check_no_kw !== '') {
		  $kw = $dbConn->real_escape_string($check_no_kw);
		  $conds[] = "a.check_no LIKE '%{$kw}%'";
		}
		
		// 4) 공통 제외 조건
		$conds[] = "a.p_code NOT LIKE 'ADD%'";

		// 5) 정렬
		$orderby = "a.stDate DESC";
		if ($order_by==='stDate_asc') $orderby = "a.stDate ASC";
		if ($order_by==='guide_asc')  $orderby = "ml.kor_name ASC, a.stDate DESC";
		if ($order_by==='pcode_asc')  $orderby = "gsm.settle_code ASC, a.stDate DESC"; // 정산코드 순

		// 6) WHERE + 최종 쿼리 (EXISTS 사용으로 타임아웃 방지)
		$where = !empty($conds) ? "WHERE ".implode(" AND ", $conds) : "";

		$query = "
		  SELECT
			a.seq_no, a.grand_eCode, a.sub_eCode, a.stDate, a.guide_id,
			a.check_out AS tg_check_out, a.check_date AS tg_check_date,".($gs_has_cno ? " a.check_no AS tg_check_no," : "")."
			a.p_code, a.p_name,
			gsm.settle_code, gsm.finance_date, gsm.report_date, gsm.check_out, gsm.check_date,
			ml.kor_name,
			-- 정산금액: arap_target_cards.php 와 같은 기준 (입금 - 식비/입장비/기타/쇼핑)
			COALESCE(gi.amt, 0) - (COALESCE(gml.amt, 0) + COALESCE(gad.amt, 0) + COALESCE(gec.amt, 0) + COALESCE(gsh.amt, 0)) AS settle_amt
		  FROM tour_guide a
		  LEFT JOIN (
			-- 한 행사(grand_eCode+sub_eCode)에 정산마스터가 중복 존재해도
			-- '가장 확정된' 1건만 사용해 목록 행 중복(뻥튀기)을 방지한다.
			-- 우선순위: 대표이사확인 > 회계확인 > 정산보고완료 > 보고일자존재 > 최신seq_no
			SELECT gm.*
			  FROM guide_setmaster gm
			  INNER JOIN (
				SELECT grand_eCode, sub_eCode,
				  SUBSTRING_INDEX(GROUP_CONCAT(seq_no ORDER BY ".guideMasterPickOrderExpr()."), ',', 1) AS pick_seq
				  FROM guide_setmaster
				 GROUP BY grand_eCode, sub_eCode
			  ) gmx
				ON gmx.grand_eCode = gm.grand_eCode
			   AND gmx.sub_eCode   = gm.sub_eCode
			   AND gmx.pick_seq    = gm.seq_no
		  ) gsm
			ON gsm.grand_eCode = a.grand_eCode
		   AND gsm.sub_eCode   = a.sub_eCode
		  LEFT JOIN member_list ml
			ON ml.userid = a.guide_id
		  LEFT JOIN (SELECT settle_code, SUM(input_amt * input_cnt) amt FROM guide_inputamt GROUP BY settle_code) gi ON gi.settle_code = gsm.settle_code
		  LEFT JOIN (SELECT settle_code, SUM(meal_pricetotal) amt FROM guide_meal GROUP BY settle_code) gml ON gml.settle_code = gsm.settle_code
		  LEFT JOIN (SELECT settle_code, SUM(e_pricetot) amt FROM guide_admission GROUP BY settle_code) gad ON gad.settle_code = gsm.settle_code
		  LEFT JOIN (SELECT settle_code, SUM(etc_amt) amt FROM guide_etcamt GROUP BY settle_code) gec ON gec.settle_code = gsm.settle_code
		  LEFT JOIN (SELECT settle_code, SUM(home_comamt) amt FROM guide_shopping GROUP BY settle_code) gsh ON gsh.settle_code = gsm.settle_code
		  $where
			AND EXISTS (
			  SELECT 1
				FROM tour_master b
			   WHERE b.grand_eCode = a.grand_eCode
				 AND b.p_code      = a.p_code
			)
		  ORDER BY $orderby
		";
		$rst1 = $dbConn->query($query);


		while($row1 = $rst1->fetch_assoc()){
			 //가이드 정산코드
			 $guide_code = getGuideCode($row1['grand_eCode'],$row1['sub_eCode']);
		/// echo $guide_code[settle_code]."TEST";
		//	 exit;
             //행사인원
			 $p_cnt = getReserveInfoCnt($row1['p_code'],$row1['stDate']);

			 //행사기간
			 $period = getPeriodbyrev($row1['p_code'],$row1['stDate']);

			 //행사코드
			 $grandCode = $row1['grand_eCode']." <br/><font color='red'>".$row1['sub_eCode'].'</font>';

			 //상태
			 $status = getGuideStatus($row1['grand_eCode'],$row1['sub_eCode']);
			 // '확인 완료' 체크는 tour_guide 에 저장된다(update_check.php). 회계·대표이사 확인 전이면 그 값으로 체크나감 표시
			 // (예전엔 guide_setmaster 만 읽어서 눌러도 새로고침하면 버튼이 다시 나왔다)
			 $check_out  = isset($row1['tg_check_out']) ? $row1['tg_check_out'] : '';
			 $check_date = isset($row1['tg_check_date']) ? substr($row1['tg_check_date'], 0, 10) : '';
			 if ($check_out == 'V' && $row1['settle_code'] != '' && !in_array(strip_tags($status), array('회계확인', '대표이사확인'))) {
			 	$status = "<font color=blue>체크나감<br />".$check_date."</font>";
			 }
			 // 탭 필터용 상태 키 (체크나감은 뒤에 날짜가 붙으므로 앞부분만)
			 $st_key = strip_tags($status);
			 if (strpos($st_key, '체크나감') === 0) $st_key = '체크나감';
			 $st_badge = gsStBadge($st_key);
			 if ($st_key === '체크나감') $st_badge .= "<div class='small text-muted'>".trim(substr(strip_tags($status), strlen('체크나감')))."</div>";
			 // '확인 완료'는 정산등록 이후(미등록 아님)만 — update_check.php 도 같은 기준으로 막는다
			 $can_chk = $check_out != 'V' && $st_key !== '미등록';

			 // 월별·상태별 요약 (건수는 목록 행 기준, 금액은 정산코드당 1번만)
			 $ym = substr($row1['stDate'], 0, 7);
			 if (!isset($gs_summary[$ym][$st_key])) $gs_summary[$ym][$st_key] = array('cnt' => 0, 'amt' => 0);
			 $gs_summary[$ym][$st_key]['cnt']++;
			 if ($row1['settle_code'] != '' && !isset($gs_seen[$row1['settle_code']])) {
				 $gs_seen[$row1['settle_code']] = 1;
				 $gs_summary[$ym][$st_key]['amt'] += $row1['settle_amt'];
			 }
			 //가이드정보
			 $korname = getinfo_dbMember($row1['guide_id']);


            echo "<tr data-st='".htmlspecialchars($st_key, ENT_QUOTES)."'>
                 <td align='center'>".($can_chk ? "<input type='checkbox' class='js-chk' value='".(int)$row1['seq_no']."' data-scode='".htmlspecialchars((string)$row1['settle_code'], ENT_QUOTES)."' data-amt='".($row1['settle_code'] != '' ? (float)$row1['settle_amt'] : 0)."' data-guide='".htmlspecialchars((string)$row1['guide_id'], ENT_QUOTES)."'>" : '')."</td>
                 <td align='center'><a href='guide_cal_m.php?division=6&pdx=2&sub=10&number=$row1[seq_no]&scode=$guide_code[settle_code]'>$guide_code[settle_code]</a></td>
				 <td align='center'><a href='guide_cal_m.php?division=6&pdx=2&sub=10&number=$row1[seq_no]&scode=$guide_code[settle_code]'>$grandCode</a></td>
				 <td align='center'><a href='guide_cal_m.php?division=6&pdx=2&sub=10&number=$row1[seq_no]&scode=$guide_code[settle_code]'>$row1[stDate]</a></td>
				 <td align='center'><a href='guide_cal_m.php?division=6&pdx=2&sub=10&number=$row1[seq_no]&scode=$guide_code[settle_code]'>$row1[p_name]</a></td>
				 <td align='center'><a href='guide_cal_m.php?division=6&pdx=2&sub=10&number=$row1[seq_no]&scode=$guide_code[settle_code]'>$period</a></td>
				 <td align='center'><a href='guide_cal_m.php?division=6&pdx=2&sub=10&number=$row1[seq_no]&scode=$guide_code[settle_code]'>$p_cnt[cnt]</a></td>
				 <td align='center'><a href='guide_cal_m.php?division=6&pdx=2&sub=10&number=$row1[seq_no]&scode=$guide_code[settle_code]'>$korname[kor_name]</a></td>
				 <td align='center'><a href='guide_cal_m.php?division=6&pdx=2&sub=10&number=$row1[seq_no]&scode=$guide_code[settle_code]'>$guide_code[report_date]</a></td>
				 <td align='center'><a href='guide_cal_m.php?division=6&pdx=2&sub=10&number=$row1[seq_no]&scode=$guide_code[settle_code]'>$guide_code[finance_date]</a></td>
				 <td align='center' class='check-date-cell'>";
                 if ($can_chk) {
				 echo "<button type='button' class='btn btn-info btn-sm check-button' data-seq-no='$row1[seq_no]'>확인 완료</button>";
                 } elseif ($check_out == 'V') {
                    echo $check_date;
                    if (!empty($row1['tg_check_no'])) echo "<br/><small>체크 ".htmlspecialchars($row1['tg_check_no'])."</small>";
                 } 
				 echo "
                 </td>
				 <td align='center'><a href='guide_cal_m.php?division=6&pdx=2&sub=10&number=$row1[seq_no]&scode=$guide_code[settle_code]'>$st_badge</a></td>
                 
                 </tr>";
        }
	}

	function gsAmt($a) { return ($a < 0 ? '-$' : '$').number_format(abs($a), 2); }

	// 상태 배지 색 (흰 글자 대비 4.5:1 이상)
	function gsStColor($st) {
		$c = array('미등록' => '#6c757d', '등록' => '#337ab7', '정산보고완료' => '#6f42c1',
		           '체크나감' => '#b35400', '대표이사확인' => '#0f766e', '회계확인' => '#15803d');
		return isset($c[$st]) ? $c[$st] : '#6c757d';
	}
	function gsStBadge($st) {
		return "<span class='gs-st' style='background:".gsStColor($st)."'>".htmlspecialchars($st)."</span>";
	}

	// 목록을 먼저 만들어 둔다 (요약표가 목록 위에 나오도록)
	$gs_summary = array();
	ob_start();
	printSingle();
	$gs_rows_html = ob_get_clean();
	$gs_sts = array('미등록', '등록', '정산보고완료', '체크나감', '대표이사확인', '회계확인');
	ksort($gs_summary);

?>
	<div id="contentwrapper" class="reservationDetailForm">
		<div class="main_content">
			<div id="jCrumbs" class="breadCrumb
			module">
				<ul>
					<li><a href="/admin"><i class="glyphicon glyphicon-home"></i></a></li>
					<li><a href="#">정산관리</a></li>
					<li>가이드정산등록</li>
				</ul>
			</div>
			<div class="row">
				<div class="col-sm-12 col-md-12">
					<form action="" name="frmName"  method="post">
						<input type="hidden" name="mode" value="search">
						<table class="table table-bordered table-condensed">
							<tr>
							  <td width="10%" class="titletd text-center">조회조건</td>
							  <td>
								<div class="row" style="row-gap:8px;">
								  <div class="col-sm-3">
									<label class="control-label" style="font-weight:600;">행사일(From)</label>
									<div class="input-group input-group-sm">
									  <input type="date" class="form-control" id="startDate1" name="startDate1"
											 max="2999-12-31" value="<?=$startDate1?>" autocomplete="off" />
									</div>
								  </div>
								  <div class="col-sm-3">
									<label class="control-label" style="font-weight:600;">행사일(To)</label>
									<div class="input-group input-group-sm">
									  <input type="date" class="form-control" id="endDate1" name="endDate1"
											 max="2999-12-31" value="<?=$endDate1?>" autocomplete="off" />
									</div>
								  </div>
								  <div class="col-sm-6">
									<label class="control-label" style="opacity:.75;">빠른 선택</label>
									<div class="btn-group btn-group-sm" role="group" id="quickRange" style="display:block;">
									  <button type="button" class="btn btn-default" data-range="7d">최근 7일</button>
									  <button type="button" class="btn btn-default" data-range="30d">최근 30일</button>
									  <button type="button" class="btn btn-default" data-range="thism">이번 달</button>
									  <button type="button" class="btn btn-default" data-range="nextm">다음 달</button>
									  <button type="button" class="btn btn-default" data-range="clear">지우기</button>
									</div>
								  </div>
								</div>

								<div class="row" style="margin-top:10px; row-gap:8px;">
								  <div class="col-sm-3">
									<label class="control-label" style="font-weight:600;">조회유형</label>
									<select name="view_type" id="view_type" class="form-control input-sm">
									  <option value="" <?=($_POST['view_type']??'')===''?'selected':''?>>전체</option>
									  <option value="unchecked" <?=($_POST['view_type']??'')==='unchecked'?'selected':''?>>체크 미완료(미확인)</option>
									  <option value="finance_done" <?=($_POST['view_type']??'')==='finance_done'?'selected':''?>>회계확인 완료</option>
									  <option value="report_missing" <?=($_POST['view_type']??'')==='report_missing'?'selected':''?>>가이드 보고 미제출</option>
									  <option value="my_guide" <?=($_POST['view_type']??'')==='my_guide'?'selected':''?>>특정 가이드</option>
									</select>
								  </div>
								  <div class="col-sm-3">
									<label class="control-label" style="font-weight:600;">정렬</label>
									<?php $ob = $_POST['order_by'] ?? 'stDate_desc'; ?>
									<select name="order_by" class="form-control input-sm">
									  <option value="stDate_desc" <?=$ob==='stDate_desc'?'selected':''?>>행사일 ↓</option>
									  <option value="stDate_asc"  <?=$ob==='stDate_asc'?'selected':''?>>행사일 ↑</option>
									  <option value="pcode_asc"   <?=$ob==='pcode_asc'?'selected':''?>>정산코드</option>
									  <option value="guide_asc"   <?=$ob==='guide_asc'?'selected':''?>>가이드명</option>
									</select>
								  </div>
								  <div class="col-sm-3">
									<label class="control-label" style="font-weight:600;">가이드ID/이름</label>
									<input type="text" class="form-control input-sm" name="guide_kw"
										   value="<?=htmlspecialchars($_POST['guide_kw']??'')?>" placeholder="예: honggildong">
								  </div>
								  <div class="col-sm-3">
									<label class="control-label" style="font-weight:600;">정산코드</label>
									<input type="text" class="form-control input-sm" name="settle_code_kw"
										   value="<?=htmlspecialchars($_POST['settle_code_kw']??'')?>" placeholder="예: GU-101512">
								  </div>
								</div>

								<div class="row" style="margin-top:10px;">
								  <div class="col-sm-3">
									<label class="control-label" style="font-weight:600;">상품명</label>
									<input type="text" class="form-control input-sm" name="pname_kw"
										   value="<?=htmlspecialchars($_POST['pname_kw']??'')?>" placeholder="상품명 키워드">
								  </div>
								  <?php if ($gs_has_cno) { ?>
								  <div class="col-sm-3">
								  	<label class="control-label" style="font-weight:600;">체크번호</label>
								  	<input type="text" class="form-control input-sm" name="check_no_kw"
								  		   value="<?=htmlspecialchars($_POST['check_no_kw']??'', ENT_QUOTES)?>" placeholder="같은 체크로 나간 행사 찾기">
								  </div>
								  <?php } ?>
								  <div class="col-sm-3" style="padding-top:22px;">
									<button type='submit' class="btn btn-primary btn-sm btn1">검색</button>
								  </div>
								</div>
							  </td>
							</tr>


						</table>
					</form>
					<br />
					<div class="row">
						<div class="col-sm-12">
							<style>
								.gs-st { display:inline-block; min-width:84px; padding:4px 10px; border-radius:12px; color:#fff; font-size:12px; font-weight:600; line-height:1.4; white-space:nowrap; text-align:center; }
							</style>
							<!-- 월별·상태별 정산금액 요약 -->
							<table class="table table-bordered table-condensed" id="settleSummary">
								<thead>
									<tr class="active">
										<th class="text-center">기간</th>
										<?php foreach ($gs_sts as $st) { ?><th class="text-center"><?=gsStBadge($st)?></th><?php } ?>
										<th class="text-center">합계</th>
									</tr>
								</thead>
								<tbody>
								<?php
									$gs_col = array();
									foreach ($gs_summary as $ym => $by_st) {
										$r_cnt = 0; $r_amt = 0;
										// 그 달 중 실제 조회기간에 걸친 구간 (예: 2026-11-13 ~ 2026-11-30)
										$m_from = $ym.'-01';
										$m_to   = date('Y-m-t', strtotime($m_from));
										if ($startDate1 > $m_from) $m_from = $startDate1;
										if ($endDate1 != '' && $endDate1 < $m_to) $m_to = $endDate1;
										echo "<tr><td class='text-center'>$m_from ~ $m_to</td>";
										foreach ($gs_sts as $st) {
											$c = isset($by_st[$st]) ? $by_st[$st] : array('cnt' => 0, 'amt' => 0);
											$r_cnt += $c['cnt']; $r_amt += $c['amt'];
											if (!isset($gs_col[$st])) $gs_col[$st] = array('cnt' => 0, 'amt' => 0);
											$gs_col[$st]['cnt'] += $c['cnt']; $gs_col[$st]['amt'] += $c['amt'];
											echo "<td class='text-right'>".($c['cnt'] ? $c['cnt']."건<br/>".gsAmt($c['amt']) : '')."</td>";
										}
										echo "<td class='text-right'><b>{$r_cnt}건<br/>".gsAmt($r_amt)."</b></td></tr>";
									}
									if (empty($gs_summary)) echo "<tr><td colspan='".(count($gs_sts) + 2)."' class='text-center'>조회된 행사가 없습니다.</td></tr>";
								?>
								</tbody>
								<?php if (!empty($gs_summary)) { $t_cnt = 0; $t_amt = 0; ?>
								<tfoot>
									<tr class="active">
										<td class="text-center"><b>합계</b></td>
										<?php foreach ($gs_sts as $st) { $c = $gs_col[$st]; $t_cnt += $c['cnt']; $t_amt += $c['amt']; ?>
										<td class="text-right"><b><?=$c['cnt']?>건<br/><?=gsAmt($c['amt'])?></b></td>
										<?php } ?>
										<td class="text-right"><b><?=$t_cnt?>건<br/><?=gsAmt($t_amt)?></b></td>
									</tr>
								</tfoot>
								<?php } ?>
							</table>
							<p class="text-muted small" style="margin-top:-12px;">정산금액 = 입금 − (식비 + 입장비 + 기타 + 쇼핑), AR/AP 대상 화면과 같은 기준. 미등록 행사는 금액 없음.</p>

							<ul class="nav nav-tabs" id="statusTabs" style="margin-bottom:10px;">
								<?php foreach (array_merge(array(''), $gs_sts) as $st) { ?>
								<li><a href="#" data-st="<?=$st?>"><?=($st === '' ? '전체' : $st)?> <span class="badge"<?=($st === '' ? '' : " style='background:".gsStColor($st)."'")?>>0</span></a></li>
								<?php } ?>
							</ul>
							<div style="margin-bottom:6px;">
								<button type="button" class="btn btn-info btn-sm" id="btnBulkCheck" disabled>선택 확인 완료 (<span class="js-chk-cnt">0</span>건)</button>
								<b class="js-chk-amt" style="margin:0 8px;"></b>
								<span class="text-muted small">탭(그룹)을 고른 뒤 표 맨 왼쪽 위 체크박스를 누르면 그 탭의 미확인 행이 모두 선택됩니다.</span>
							</div>
							<table id='ctable' class="table table-striped table-bordered table-hover table-condensed js-productTable">
								<thead>
									<tr>
									    <th class="text-center"><input type="checkbox" id="chkAll" title="지금 보이는 탭(그룹)의 미확인 행 전체 선택"></th>
									    <th>가이드정산코드</th>
										<th>행사코드</th>
										<th>행사일</th>
										<th>행사명</th>
										<th>행사기간</th>
										<th>행사인원</th>
										<th>가이드명</th>
										<th>기이드제출날짜</th>
										<th>회계확인날짜</th>
										<th>체크 확인일</th>
										<th>상태</th>
										
										</tr>
								</thead>
								<tbody>
									<?php echo $gs_rows_html; ?>

								</tbody>
							</table>
						</div>
					</div>
				</div></div>
		</div>

	</div>
    <?php
		include "include/side_m.php"
	?>
    <script>
		$(document).ready(function () {

            var dateToday = new Date()

			// 상태 탭 필터 (선택 탭은 상세 다녀와도 유지)
			var curSt = '';
			try { curSt = localStorage.getItem('guide_settle_tab') || ''; } catch (e) {}
			if (!$('#statusTabs a[data-st="' + curSt + '"]').length) curSt = '';

			$.fn.dataTable.ext.search.push(function (settings, data, idx) {
				if (settings.nTable.id !== 'ctable' || curSt === '') return true;
				return $(settings.aoData[idx].nTr).attr('data-st') === curSt;
			});

			var oTable = $('#ctable').dataTable({
				stateSave: true,
				pageLength: 100,
				searching: true, // 탭 필터(ext.search)용. 전역 기본값이 false라 켜되 검색창(f)은 dom에서 뺀다
				dom: "<'row'<'col-sm-12'tr>><'row'<'col-sm-5'i><'col-sm-7'p>>",
				columnDefs: [{ orderable: false, targets: 0 }], // 체크박스 열
				"order": [[ 3, "asc" ]]
			});
			var api = oTable.api();

			$(".dataTables_length").css({ "display" :"none" });

			// 탭별 건수
			var stCnt = { '': 0 };
			$(api.rows().nodes()).each(function () {
				var s = $(this).attr('data-st');
				stCnt[s] = (stCnt[s] || 0) + 1;
				stCnt['']++;
			});
			$('#statusTabs a').each(function () {
				$(this).find('.badge').text(stCnt[$(this).attr('data-st')] || 0);
			});
			$('#statusTabs a[data-st="' + curSt + '"]').parent().addClass('active');

			$('#statusTabs').off('click.stTab').on('click.stTab', 'a', function (e) {
				e.preventDefault();
				curSt = $(this).attr('data-st');
				try { localStorage.setItem('guide_settle_tab', curSt); } catch (err) {}
				$(this).parent().addClass('active').siblings().removeClass('active');
				clearChecks(); // 다른 탭에서 고른 행이 숨은 채 처리되지 않게
				api.page('first').draw(false);
			});

			// ---- '확인 완료' (체크나감): 행별 버튼 + 체크박스 일괄, 한 체크로 나간 행사들에 같은 체크번호 ----
			function chkBoxes() { return $(api.rows().nodes()).find('.js-chk'); } // 모든 페이지의 행
			function money(a) { return (a < 0 ? '-$' : '$') + Math.abs(a).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
			// 선택 행의 정산금액 합계 (금액은 정산코드당 1번 — 요약표와 같은 기준) 와 가이드 수
			function selInfo($boxes) {
				var seen = {}, guides = {}, amt = 0, ng = 0;
				$boxes.each(function () {
					var sc = $(this).attr('data-scode'), g = $(this).attr('data-guide');
					if (sc && !seen[sc]) { seen[sc] = 1; amt += parseFloat($(this).attr('data-amt')) || 0; }
					if (!guides[g]) { guides[g] = 1; ng++; }
				});
				return { amt: amt, guides: ng };
			}
			function refreshBulk() {
				var $sel = chkBoxes().filter(':checked'), n = $sel.length;
				$('#btnBulkCheck').prop('disabled', n === 0).find('.js-chk-cnt').text(n);
				$('.js-chk-amt').text(n ? '정산금액 합계 ' + money(selInfo($sel).amt) : '');
			}
			function clearChecks() {
				chkBoxes().prop('checked', false);
				$('#chkAll').prop('checked', false);
				refreshBulk();
			}
			// 체크번호 입력 (취소하면 null). 체크번호 컬럼이 없으면 예전처럼 확인만 받는다.
			var HAS_CNO = <?=$gs_has_cno ? 'true' : 'false'?>;
			function askCheckNo($boxes) {
				var info = selInfo($boxes);
				var head = $boxes.length + '건 / 정산금액 합계 ' + money(info.amt)
					+ (info.guides > 1 ? '\n※ 가이드가 ' + info.guides + '명입니다. 한 체크로 나간 행사가 맞는지 확인하세요.' : '');
				if (!HAS_CNO) return confirm(head + '\n확인 완료 처리합니다.') ? '' : null;
				var no = prompt(head + '\n같은 체크로 나간 행사입니다. 체크번호를 입력하세요.');
				if (no === null) return null;
				no = $.trim(no);
				if (!/^[0-9A-Za-z#\- ]{1,30}$/.test(no)) { alert('체크번호를 입력하세요. (숫자·영문·-·# 30자 이내)'); return null; }
				return no;
			}
			// 머리 체크박스: 지금 탭(그룹)에 걸러진 행 전체(다른 페이지 포함)를 선택/해제
			$('#chkAll').off('change.bulk').on('change.bulk', function () {
				var on = this.checked;
				chkBoxes().prop('checked', false);
				if (on) $(api.rows({ search: 'applied' }).nodes()).find('.js-chk').prop('checked', true);
				refreshBulk();
			});
			$('#ctable').off('change.bulk').on('change.bulk', '.js-chk', refreshBulk);

			var GS_TOKEN = <?=json_encode(GS_CHK_TOKEN)?>;
			function sendCheck(ids, checkNo, onFail) {
				return $.ajax({
					url: 'update_check.php',
					method: 'POST',
					data: { seq_nos: ids.join(','), check_no: checkNo, gs_token: GS_TOKEN }, // 배열 대신 문자열 (max_input_vars 제한 회피)
					dataType: 'json'
				}).done(function (response) {
					if (response.status === 'success') {
						var missing = response.requested - response.found, already = response.found - response.updated;
						if (missing > 0 || already > 0) {
							alert(response.updated + '건 처리했습니다.'
								+ (already > 0 ? '\n' + already + '건은 이미 확인된 상태였습니다.' : '')
								+ (missing > 0 ? '\n' + missing + '건은 찾을 수 없습니다(삭제된 행).' : ''));
						}
						// 상태 탭·요약·확인일을 DB 값으로 다시 보여 준다 (검색조건은 세션, 탭은 localStorage 로 유지)
						location.href = location.pathname + location.search;
					} else {
						alert('업데이트 실패: ' + response.message);
						if (onFail) onFail();
					}
				}).fail(function (xhr, status, error) {
					alert('AJAX 오류 발생: ' + status + ' - ' + error);
					console.error(xhr.responseText);
					if (onFail) onFail();
				});
			}

			$('#btnBulkCheck').off('click.bulk').on('click.bulk', function () {
				var $sel = chkBoxes().filter(':checked');
				var ids = $sel.map(function () { return this.value; }).get();
				if (!ids.length) return;
				var no = askCheckNo($sel);
				if (no === null) return;
				$(this).prop('disabled', true);
				sendCheck(ids, no, refreshBulk);
			});

			// 행별 '확인 완료' 버튼
			$('#ctable').off('click.chk1').on('click.chk1', '.check-button', function () {
				var $button = $(this);
				var no = askCheckNo($button.closest('tr').find('.js-chk'));
				if (no === null) return;
				$button.prop('disabled', true);
				sendCheck([String($button.data('seq-no'))], no, function () { $button.prop('disabled', false); });
			});


			// 빠른 기간 프리셋
			// 행사일 기간 빠른 선택
			$('#quickRange button').on('click', function(){
			  const v = $(this).data('range');
			  const now = new Date();
			  const toISO = d => d.toISOString().slice(0,10);

			  let s = '', e = '';
			  if (v==='7d')   { e = now; const sdt=new Date(now); sdt.setDate(now.getDate()-7); s = sdt; }
			  if (v==='30d')  { e = now; const sdt=new Date(now); sdt.setDate(now.getDate()-30); s = sdt; }
			  if (v==='thism'){ const sdt=new Date(now.getFullYear(),now.getMonth(),1);
								const edt=new Date(now.getFullYear(),now.getMonth()+1,0);
								s=sdt; e=edt; }
			  if (v==='nextm'){ const sdt=new Date(now.getFullYear(),now.getMonth()+1,1);
								const edt=new Date(now.getFullYear(),now.getMonth()+2,0);
								s=sdt; e=edt; }
			  if (v==='clear'){ $('#startDate1, #endDate1').val(''); return; }

			  $('#startDate1').val(toISO(s));
			  $('#endDate1').val(toISO(e));
			});



		})

	</script>
    </body>
</html>