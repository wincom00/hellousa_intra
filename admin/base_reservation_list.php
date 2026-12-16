
<?php
    include "include/header.php";
	//include "include/inc_base.php";
	if ($_COOKIE[MEMLOGIN_ADMIN_HELLO] != "") {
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
	if ($estimateCode) {
		$crev =$estimateCode;

	}
	if ($ty == 1) {
        $pcap = "직접예약현황";
	} else if ($ty == 2) {
        $pcap = "웹예약현황";
	} else if ($ty == 3) {
        $pcap = "업체예약현황";
	}
	
	
?>
	<div id="contentwrapper" class="productDetailForm">
		<div class="main_content">
			<div id="jCrumbs" class="breadCrumb 
			module">
				<ul>
					<li><a href="/admin"><i class="glyphicon glyphicon-home"></i></a></li>
					<li><a href="#">예약관리</a></li>
					<li><a href="#">예약관리</a></li>
					<li><?= $pcap ?></li>
				</ul>
			</div>
			<div class="row">
				<div class="col-sm-12 col-md-12">
					<form action="<?= $PHP_SELF ?>?division=<?=$division?>&pdx=<?=$pdx?>&sub=<?=$sub?>&ty=<?=$ty?>" enctype="multipart/form-data" name="base_code" id="base_code" method="post" >
						<input type="hidden" name="mode" value="search">
						<table class="table table-bordered table-condensed">
						    
							<tr>
								<td width="10%" class="titletd text-center">예약고객명</td>
								<td width="40%" class="">
									<input type="text" id="cname" name="cname" class="inpubase" value="<?=$cname?>"/>
								</td>
								<td width="10%" class="titletd text-center">예약번호</td>
								<td width="40%" class="">
									<input type="text" id="crev" name="crev" class="inpubase" value="<?=$crev?>"/>
								</td>
							</tr>
							<tr>
								<td width="10%" class="titletd text-center">이메일</td>
								<td width="40%" class=""><input type="text" id="cemail" name="cphone" class="inpubase" value="<?=$cemail?>" autocomplete=off /></td>
								<td width="10%" class="titletd text-center">출발일</td>
								<td width="40%" class="">
									<div class="row">
										<div class="col-sm-6">
											<input type="text" id="startDate1" name="startDate1" class="inpubase tourDate1" value="<?=$startDate1?>" autocomplete=off />
										</div>
										
									</div>
								</td>
							</tr>
							<tr>
								<td colspan="4" class="text-center"><button type='submit' class="btn btn-primary btn-sm btn1">검색</button></td>
							</tr>
						</table>

						
					</form>

					<br />
					<div class="row">
						<div class="col-sm-12">
							<style>.js-revTable td.nw { white-space: nowrap; }</style>
							<table class="table table-striped table-bordered table-hover table-condensed js-revTable">
								<thead>
								   
									<tr>
										<th>투어종류</th>
										<th>대표예약번호</th>
										<th>예약번호</th>
										<th>상품명</th>
										<th>예약자</th>
										<th>인원</th>
										<th>최종결제금액</th>
										<th>잔액</th>
										<th>소유사</th>
										<th>출발일</th>
										<th>접수일</th>
										<th>최종수정일</th>
										<th>접수상태</th>
										<th>담당자</th>
									</tr>
								</thead>
								<tbody>
									
								</tbody>
							</table>
						</div>
					</div>
					
				</div><!-- -->
			</div>                
		</div>

	</div>
    <?php
		include "include/side_m.php"
	?>
    <script>
		$(document).ready(function () {
		       $.ajaxSetup({async:false});
				pt.initReservationList()
				pt1.initProductDetailForm2()
				var dateToday = new Date()
			    $('.tourDate1').datepicker({
					format: "yyyy-mm-dd",
					autoclose: true,
					startDate: dateToday
			    });
				$( ".btnchk" ).click(function() {
					
					if ($("#startDate1").val() == "") {
						alert("출발일을 입력하세요!");
						$("#startDate1").focus();
						return false;
				    }
					

				});
				$('.js-revTable').DataTable({
				"bProcessing": true,
				"bServerSide": true,
				"pageLength": 50, 
				"bFilter": false,
				"dom": 'Bfrtip',
				"buttons": [
					'copy', 'csv', 'excel', 'print'
				],
				"sServerMethod": "POST",
				"order": [[ 11, "desc" ]],
				"sAjaxSource": "allprocess.php?division=<?=$division?>&pdx=<?=$pdx?>&sub=<?=$sub?>&ty=<?=$ty?>&cname=<?=$cname?>&startDate1=<?=$startDate1?>&crev=<?=$crev?>&cemail=<?=$cemail?>",
				// 짧은 값(nw)은 줄바꿈 금지, 상품명/예약자는 폭 고정 — 예약자에 긴 메모가 있어도 열 비율 유지
				"bAutoWidth": false,
				"aoColumns": [ 
					{"sClass": "tcenter nw"},
					{"sClass": "tleft nw"},
					{"sClass": "tleft nw"},
					{"sClass": "tleft", "sWidth": "24%"},
					{"sClass": "tcenter", "sWidth": "12%"},
					{"sClass": "tcenter nw"},
					{"sClass": "tright nw"},
					{"sClass": "tright nw"},
					{"sClass": "tcenter nw"},
					{"sClass": "tcenter nw"},
					{"sClass": "tcenter nw"},
					{"sClass": "tcenter", "sWidth": "7%"},
					{"sClass": "tcenter nw"},
					{"sClass": "tleft nw"}
				],
				// 에러 핸들링 추가
				"fnServerData": function(sSource, aoData, fnCallback, oSettings) {
					oSettings.jqXHR = $.ajax({
						"dataType": 'json',
						"type": "POST",
						"url": sSource,
						"data": aoData,
						"success": function(json) {
							if (json.error) {
								alert('데이터 로드 중 오류가 발생했습니다:\n' + json.error);
								// 빈 데이터로 테이블 초기화
								fnCallback({
									"sEcho": json.sEcho,
									"iTotalRecords": 0,
									"iTotalDisplayRecords": 0,
									"aaData": []
								});
							} else {
								fnCallback(json);
							}
						},
						"error": function(xhr, error, thrown) {
							console.error('AJAX Error:', error);
							console.error('Response:', xhr.responseText);
							
							alert('서버와의 통신 중 오류가 발생했습니다.\n' + 
								  '상태: ' + xhr.status + '\n' + 
								  '오류: ' + error);
							
							// 빈 데이터로 테이블 초기화
							fnCallback({
								"sEcho": 0,
								"iTotalRecords": 0,
								"iTotalDisplayRecords": 0,
								"aaData": []
							});
						}
					});
				},
				// 언어 설정 (선택사항)
				"language": {
					"emptyTable": "데이터가 없습니다.",
					"lengthMenu": "페이지당 _MENU_ 개씩 보기",
					"info": "전체 _TOTAL_개 중 _START_ - _END_",
					"infoEmpty": "데이터 없음",
					"infoFiltered": "(전체 _MAX_ 개 중 검색결과)",
					"search": "검색:",
					"zeroRecords": "검색된 데이터가 없습니다.",
					"loadingRecords": "로딩중...",
					"processing": "처리중...",
					"paginate": {
						"first": "첫 페이지",
						"last": "마지막 페이지",
						"next": "다음",
						"previous": "이전"
					}
				}
			});
		})
		
	</script>
    </body>
</html>
