<?php
// 버스 기간별 요금(getBusRate) 우선순위 검증 — CLI 전용. 실행: php admin/tests/bus_rate_check.php
// 기본은 이 PC 로컬 복사본 DB(hellousa_local). dbconn.php 연결(라이브 RDS)로 돌리려면: BUS_CHECK_LIVE=1 php admin/tests/bus_rate_check.php
// 가짜 차량(ZZBUS*) 요금·가짜 행사(ZZTEST*)를 트랜잭션 안에서 넣고 확인한 뒤 ROLLBACK → DB에 흔적 없음.
if (PHP_SAPI !== 'cli') { header('HTTP/1.1 404 Not Found'); exit; }
chdir(__DIR__.'/../include');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
if (getenv('BUS_CHECK_LIVE')) include_once 'dbconn.php';
else $dbConn = new mysqli('127.0.0.1', 'root', '', 'hellousa_local');
include_once 'func_list.php';
include_once 'dong_func.php';
if (!busRateReady()) exit("bus_rate 테이블이 없거나 BUS_RATE_AUTO=false\n");

$dbConn->autocommit(false);
$fail = 0;
function ck($label, $got, $want) {
    global $fail;
    $ok = ((string)$got === (string)$want);
    if (!$ok) $fail++;
    printf("  %-4s %-44s 기대 %-8s 결과 %s\n", $ok ? 'OK' : 'FAIL', $label, var_export($want, true), var_export($got, true));
}
function rate($bus, $pcode, $s, $e, $r) {
    global $dbConn;
    $dbConn->query("INSERT INTO bus_rate (bus_id, p_code, season_name, start_date, end_date, rate, memo, userid, wdate)
                    VALUES ('$bus', '$pcode', '', '$s', '$e', $r, 'check', 'cli', now())");
}
function br($bus, $pcode, $date) { $r = getBusRate($bus, $pcode, $date); return $r ? (float)$r['rate'] : 'null'; }

rate('ZZBUS1', '',     '2026-01-01', '2026-12-31', 100);   // 전체상품 연중
rate('ZZBUS1', 'PX01', '2026-01-01', '2026-12-31', 450);   // 상품 연중
rate('ZZBUS1', 'PX01', '2026-07-01', '2026-08-31', 500);   // 상품 성수기
rate('ZZBUS1', 'PX01', '2026-07-01', '2026-08-31', 520);   // 같은 기간 나중 등록
rate('ZZBUS1', '',     '2026-07-04', '2026-07-04', 999);   // 전체상품 특정일 (상품 지정보다 뒤)

ck('상품 연중', br('ZZBUS1', 'PX01', '2026-03-10'), 450);
ck('상품 성수기 > 연중, 같은 기간은 최근 등록', br('ZZBUS1', 'PX01', '2026-07-15'), 520);
ck('상품 지정 > 전체상품 특정일', br('ZZBUS1', 'PX01', '2026-07-04'), 520);
ck('다른 상품은 전체상품 요금', br('ZZBUS1', 'PX99', '2026-03-10'), 100);
ck('다른 상품 특정일', br('ZZBUS1', 'PX99', '2026-07-04'), 999);
ck('기간 밖', br('ZZBUS1', 'PX01', '2027-01-01'), 'null');
ck('요금 없는 차량', br('ZZBUS2', 'PX01', '2026-03-10'), 'null');
ck('경계일 시작', br('ZZBUS1', 'PX01', '2026-07-01'), 520);
ck('경계일 종료', br('ZZBUS1', 'PX01', '2026-08-31'), 520);


// ── 차량 자동정산 (buildCarAutoSettle · saveCarAutoSettle · 담당자 저장분 보호 · 상태 문구) ──
function tg($g, $s, $bus, $num, $pcode, $date) {
    global $dbConn;
    $dbConn->query("INSERT INTO tour_guide (grand_eCode, sub_eCode, c_id, bus_num, p_code, stDate) VALUES ('$g', '$s', '$bus', '$num', '$pcode', '$date')");
}
tg('ZZTEST-G1', 'ZZTEST-S1', 'ZZBUS1', '1', 'PX01', '2026-07-15');
$spec = array(array('c_code' => '', 'etc_code' => '1000', 'rate' => '30', 'cnt' => ''));
$b = buildCarAutoSettle('ZZTEST-G1', 'ZZTEST-S1', $spec);
ck('차량비 = 요금표 (상품 성수기)', $b['car_amt'], 520);
ck('기타비용 수량 비우면 차량당 1', $b['etc_amt'], 30);
ck('합계', $b['total'], 550);
ck('요금 다 있음 → missing 없음', count($b['missing']), 0);
ck('저장 전 상태', hotelSettleState('ZZTEST-G1', 'ZZTEST-S1', false, 'car'), 'NONE');
ck('자동정산 저장', saveCarAutoSettle('ZZTEST-G1', 'ZZTEST-S1', $spec, 'check')['total'], 550);
ck('저장 후 상태', hotelSettleState('ZZTEST-G1', 'ZZTEST-S1', false, 'car'), 'AUTO');
ck('목록 문구', getCarStStatus('ZZTEST-G1', 'ZZTEST-S1', ''), '정산대기');
$r = $dbConn->query("SELECT (SELECT SUM(bus_amt) FROM car_settle WHERE grand_eCode='ZZTEST-G1') a, (SELECT SUM(etc_amt) FROM car_settleetc WHERE grand_eCode='ZZTEST-G1') e, (SELECT real_amt FROM car_settlesum WHERE grand_eCode='ZZTEST-G1') t")->fetch_assoc();
ck('저장된 차량비·기타·합계', $r['a'].'/'.$r['e'].'/'.$r['t'], '520.00/30.00/550.00');
ck('재계산(AUTO) 은 다시 저장됨', saveCarAutoSettle('ZZTEST-G1', 'ZZTEST-S1', $spec, 'check')['total'], 550);
ck('재계산 후 합계행 1개', $dbConn->query("SELECT COUNT(*) c FROM car_settlesum WHERE grand_eCode='ZZTEST-G1'")->fetch_assoc()['c'], 1);
$dbConn->query("UPDATE car_settlesum SET status='WAIT' WHERE grand_eCode='ZZTEST-G1'");
ck('담당자 저장(WAIT) 은 덮어쓰지 않음', saveCarAutoSettle('ZZTEST-G1', 'ZZTEST-S1', $spec, 'check') === false ? 'false' : 'saved', 'false');
ck('WAIT 상태는 보호', hotelSettleState('ZZTEST-G1', 'ZZTEST-S1', false, 'car'), 'DONE');
$rows = fillSettleListRows(array(array('grand_eCode' => 'ZZTEST-G1', 'sub_eCode' => 'ZZTEST-S1', 'p_code' => 'PX01', 'stDate' => '2026-07-15')));
ck('목록 일괄조회 문구·상태', $rows[0]['car_status'].'/'.$rows[0]['car_state'].'/'.$rows[0]['hotel_status'], '정산대기/DONE/미등록');
ck('목록 일괄 지문 = hotelSettleVersion', $rows[0]['car_ver'] === hotelSettleVersion('ZZTEST-G1', 'ZZTEST-S1', 'car') ? 'same' : $rows[0]['car_ver'], 'same');
tg('ZZTEST-G2', 'ZZTEST-S2', 'ZZBUS2', '1', 'PX01', '2026-07-15');
tg('ZZTEST-G3', 'ZZTEST-S3', '', '1', 'PX01', '2026-07-15');
ck('요금 없는 차량 → missing', implode(',', buildCarAutoSettle('ZZTEST-G2', 'ZZTEST-S2')['missing']), 'ZZBUS2');
ck('차량 미배정 → missing 빈 값', count(buildCarAutoSettle('ZZTEST-G3', 'ZZTEST-S3')['missing']), 1);
ck('요금 없는 차량은 저장 안 함', saveCarAutoSettle('ZZTEST-G2', 'ZZTEST-S2', array(), 'check') === false ? 'false' : 'saved', 'false');

$dbConn->rollback();
$left = $dbConn->query("SELECT (SELECT COUNT(*) FROM bus_rate WHERE bus_id LIKE 'ZZBUS%') + (SELECT COUNT(*) FROM tour_guide WHERE grand_eCode LIKE 'ZZTEST%') + (SELECT COUNT(*) FROM car_settlesum WHERE grand_eCode LIKE 'ZZTEST%') + (SELECT COUNT(*) FROM car_settle WHERE grand_eCode LIKE 'ZZTEST%') c")->fetch_assoc();
ck('ROLLBACK 후 남은 테스트 행', $left['c'], 0);
echo $fail ? "\n실패 $fail 건\n" : "\n전부 통과\n";
exit($fail ? 1 : 0);
