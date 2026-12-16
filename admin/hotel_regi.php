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
	if($Mode == "del")
	{
		$qry1 = "delete from product_hotel where seq_no= '$id'";
		$rst1 = $dbConn->query($qry1);
	}
	
	function printVendor(){
			
			global $dbConn,$division,$g_nm,$pdx,$sub;
			if ($g_nm != "") {

				$gudnm = "&& h_name like '%$g_nm%' ";
			} else {

				$gudnm = "";

			}
			
			$qry1 = "select * from product_hotel where 1=1 $gudnm  order by h_name asc";
			$rst1 = $dbConn->query($qry1);

			// 객실요금(hotel_rate ROOM) 설정 현황 + 앞으로 배정된 숙박일 중 요금 없는 날 (호텔정산 자동계산과 같은 숙박일 규칙)
			$hr_ready = hotelRateReady();
			$hr_sum = array(); $hr_gap = array();
			$hr_today = date('Y-m-d'); // DB 세션 타임존 대신 PHP(New York) 기준 날짜를 SQL·화면에 같이 사용
			if ($hr_ready) {
				$rst = $dbConn->query("SELECT h_code, COUNT(*) AS c, MAX(end_date) AS mx FROM hotel_rate WHERE item_code = 'ROOM' GROUP BY h_code");
				while ($r = $rst->fetch_assoc()) $hr_sum[$r['h_code']] = $r;
				$rst = $dbConn->query("SELECT a.hotel_code, COUNT(*) AS n, MIN(a.d) AS first_d
					FROM (SELECT DISTINCT hotel_code,
					             CASE WHEN day >= 1 THEN DATE_ADD(stDate, INTERVAL day - 1 DAY)
					                  WHEN stDate_sub IS NOT NULL AND stDate_sub <> '0000-00-00' THEN stDate_sub ELSE stDate END AS d
					      FROM hotel_assign WHERE hotel_code <> '' AND stDate >= DATE_SUB('$hr_today', INTERVAL 60 DAY)) a
					WHERE a.d >= '$hr_today'
					  AND NOT EXISTS (SELECT 1 FROM hotel_rate r WHERE r.h_code = a.hotel_code AND r.item_code = 'ROOM' AND a.d BETWEEN r.start_date AND r.end_date)
					GROUP BY a.hotel_code");
				while ($r = $rst->fetch_assoc()) $hr_gap[$r['hotel_code']] = $r;
			}

			while($row1 = $rst1->fetch_assoc()){

				// 정렬값: 0 예정숙박 요금없음 > 1 미설정 > 2 기간만료 > 3 설정
				$hc = $row1['h_code'];
				if (!$hr_ready) {
					$hr_cell = '-'; $hr_ord = 9;
				} else {
					if (!isset($hr_sum[$hc])) {
						$hr_cell = "<span class='label label-default'>미설정</span>"; $hr_ord = 1;
					} else if ($hr_sum[$hc]['mx'] < $hr_today) {
						$hr_cell = "<span class='label label-warning'>기간만료</span> <small>~{$hr_sum[$hc]['mx']}</small>"; $hr_ord = 2;
					} else {
						$hr_cell = "<span class='label label-success'>설정</span> <small>{$hr_sum[$hc]['c']}건 ~{$hr_sum[$hc]['mx']}</small>"; $hr_ord = 3;
					}
					if (isset($hr_gap[$hc])) {
						$hr_cell .= "<br><small class='text-danger'>배정된 숙박 {$hr_gap[$hc]['n']}일 요금없음 ({$hr_gap[$hc]['first_d']}~)</small>"; $hr_ord = 0;
					}
					$hr_cell = "<a href='hotel_regi_m.php?division=".(int)$division."&pdx=".(int)$pdx."&sub=".(int)$sub."&pcode=".urlencode($hc)."#hotelRate'>$hr_cell</a>";
				}
			
				$cinfo1=codebaseName($row1['p_typem']);
			    $cinfo2=codebaseName($row1['p_types']);
				echo "<tr bgcolor=#FFFFFF>
				<td align=left>$cinfo1[comment]:$cinfo2[comment]</td>
				<td height=25>&nbsp;$row1[h_code]</td>
				<td align=center>$row1[h_name]</td>
				<td align=center>$row1[h_sname]</td>
				<td align=center>$row1[h_grade]</td>
				<td align=center>$row1[hd_price]</td>
				<td align=center data-order='$hr_ord'>$hr_cell</td>
				<td align=center><a href=hotel_regi_m.php?division=$division&pdx=$pdx&sub=$sub&pcode=$row1[h_code]>수정</a> | <a href=\"javascript:del($row1[seq_no])\">삭제</a></td>
				</tr>";


			}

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
						호텔등록
					</li>
				</ul>
			</div>
			
		<div class="row">
				<div class="col-sm-12 col-md-12">
					  <form action="<?= $PHP_SELF ?>?division=<?=$division?>&pdx=<?=$pdx?>&sub=<?=$sub?>" enctype="multipart/form-data" name="base_code" id="base_code" method="post">
			          <input type="hidden" name="mode" value="search">
						<table class="table table-striped table-bordered table-condensed">
						    <tbody>
							   <tr>
							      <td width=10%  class="titletd" style="vertical-align: middle;">호텔명 </td>
								  <td width=20% style='border:0;' class="conttd"><input width=30%  type="text" id="g_nm" name="g_nm" class="inpubase lg" value="<?=$g_nm?>"/></td>
								  <td width=5%  class="conttd"><button type='submit' class="btn btn-primary btn-sm btn1">검색</button> </td>
								  <td class="conttd"><a href='hotel_regi_m.php?division=<?=$division?>&pdx=<?=$pdx?>&sub=<?=$sub?>' class="btn btn-primary btn-sm btn1">추가</a> </td>
                               </tr> 
							</tbody>
						</table>
					 </form>
					  <table class="table table-striped table-bordered mediaTable js-hotelListTable">
						<thead>
							<tr>
							    <th width=10% class="essential">호텔분류</th>
								<th width=10% class="essential">호텔코드</th>
								<th width=20% class="essential">호텔명</th>
								<th width=10% class="essential">호텔닉네임</th>
								<th width=10% class="essential">호텔등급</td>
								<th width=10% class="essential">호텔표시용<br />가격</td>
								<th width=12% class="essential">객실요금</th>
								<th width=10% class="essential">수정|삭제</td>

							    
							</tr>
						</thead> 
							
						<?php printVendor(); ?>
					  </table>
                     
				</div><!-- -->
		</div>                
		</div>
	  </div>

	</div>

    <?php
		include "include/side_m.php"
	?>
    
    <script>
	    $(document).ready(function () {
			pt1.initHotelList()
		})
		function del(id){
			
			if(confirm("삭제할까요?") == true)
			{
				location.replace('hotel_regi.php?Mode=del&division=<?=$division?>&pdx=<?=$pdx?>&sub=<?=$sub?>&id=' + id);
			}
			else return;
		}
		
		
	</script>


    </body>
</html>

      
      