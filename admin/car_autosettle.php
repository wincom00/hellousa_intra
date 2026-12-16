<?php
// 차량정산 일괄 자동정산 — car_settle.php 에서 AJAX 호출, JSON 응답 (hotel_autosettle.php 와 같은 구조)
//   act=preview : 선택 행사 금액 계산만 (실시간 요약)
//   act=save    : 같은 계산 결과를 저장 (saveCarAutoSettle — 자동정산분은 교체, 담당자 저장분은 건너뜀, status='AUTO')
//   act=confirm : 정산대기(AUTO·WAIT) 행사를 저장된 금액 그대로 정산확인(DONE)
// 미리보기와 저장이 같은 함수(buildCarAutoSettle)를 쓰므로 화면 금액 = 저장 금액.
if (session_status() === PHP_SESSION_NONE) session_start();
include "include/inc_base.php";
header('Content-Type: application/json; charset=utf-8');

function ca_out($arr){ echo json_encode($arr); exit; }

if (empty($user_dbinfo['userid']) || !(hasMenuAccess(6, 1, 15) || hasMenuAccess(6, 1, 10))) {
    header('HTTP/1.1 403 Forbidden');
    ca_out(array('error' => '권한이 없습니다. 다시 로그인하세요.'));
}
if (!busRateReady()) ca_out(array('error' => '버스 요금표가 준비되지 않았습니다.'));

$ca_act = isset($_POST['act']) && in_array($_POST['act'], array('save', 'confirm'), true) ? $_POST['act'] : 'preview';
// 저장·정산확인은 car_settle.php 화면의 토큰이 있어야 함 (미리보기는 계산만)
if ($ca_act != 'preview' && ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['car_settle_csrf'])
    || !isset($_POST['csrf_token']) || !is_string($_POST['csrf_token']) || !hash_equals($_SESSION['car_settle_csrf'], $_POST['csrf_token']))) {
    ca_out(array('error' => '화면을 새로고침한 뒤 다시 시도하세요.'));
}
$ca_events = (isset($_POST['events']) && is_array($_POST['events'])) ? array_values(array_unique($_POST['events'])) : array();
if (count($ca_events) > 200) ca_out(array('error' => '한 번에 200건까지 처리할 수 있습니다.'));

if ($ca_act == 'confirm') {
    $ca_done = 0; $ca_skip = array();
    $ca_ver = (isset($_POST['ver']) && is_array($_POST['ver'])) ? $_POST['ver'] : array();
    foreach ($ca_events as $ev) {
        $pp = explode('|', (string)$ev, 2);
        if (count($pp) != 2 || $pp[0] == '' || $pp[1] == '') continue;
        $g = $dbConn->real_escape_string($pp[0]);
        $s = $dbConn->real_escape_string($pp[1]);
        $want = isset($ca_ver[$ev]) && is_string($ca_ver[$ev]) ? $ca_ver[$ev] : '';
        // car_save.php 와 같은 행사 잠금 안에서, 목록을 연 뒤 정산 행이 하나도 바뀌지 않았을 때만 확인 (car_cal2 와 같은 지문)
        $ok = false;
        if ($want != '' && $dbConn->begin_transaction()) {
            $lock = $dbConn->query("SELECT seq_no FROM tour_guide WHERE grand_eCode='$g' AND sub_eCode='$s' LIMIT 1 FOR UPDATE");
            $r = $lock ? $dbConn->query("SELECT seq_no, status, real_amt FROM car_settlesum WHERE grand_eCode='$g' AND sub_eCode='$s' ORDER BY seq_no DESC LIMIT 1") : false;
            $sum = $r ? $r->fetch_assoc() : null;
            $ok = $sum && in_array($sum['status'], array('AUTO', 'WAIT'), true) && hotelSettleVersion($pp[0], $pp[1], 'car') === $want
                && $dbConn->query("UPDATE car_settlesum SET status='DONE' WHERE seq_no=".(int)$sum['seq_no']." AND status IN ('AUTO','WAIT')")
                && $dbConn->affected_rows == 1;
            $ok = $ok && $dbConn->commit();
            if (!$ok) $dbConn->rollback();
        }
        if ($ok) $ca_done++;
        else $ca_skip[] = $pp[0].' / '.$pp[1];
    }
    ca_out(array('confirmed' => $ca_done, 'skipped' => $ca_skip));
}

// 일괄등록 패널의 기타비용 지정 행 — 차량 기타비용은 요금표가 없으므로 RATE 필수, 수량 비우면 차량당 1
$ca_specs = array();
$p_ec = isset($_POST['etc_code']) ? (array)$_POST['etc_code'] : array();
$p_eb = isset($_POST['etc_car']) ? (array)$_POST['etc_car'] : array();
$p_er = isset($_POST['etc_rate']) ? (array)$_POST['etc_rate'] : array();
$p_en = isset($_POST['etc_cnt']) ? (array)$_POST['etc_cnt'] : array();
foreach ($p_ec as $i => $code) {
    $code = trim((string)$code);
    if ($code == '') continue;
    $rate = isset($p_er[$i]) ? str_replace(',', '', trim((string)$p_er[$i])) : '';
    $cnt  = isset($p_en[$i]) ? trim((string)$p_en[$i]) : '';
    if (!is_numeric($rate) || $rate < 0 || $rate > 1000000
        || ($cnt !== '' && (!is_numeric($cnt) || $cnt < 0 || $cnt > 1000))) {
        ca_out(array('error' => '기타비용 RATE는 필수, RATE는 0~1,000,000, 수량은 0~1,000 숫자로 입력하세요.'));
    }
    $ca_specs[] = array('c_code' => isset($p_eb[$i]) ? trim((string)$p_eb[$i]) : '', 'etc_code' => $code, 'rate' => $rate, 'cnt' => $cnt);
}

// 이름표
$ca_cname = array();
$rst = $dbConn->query("SELECT bus_id, bus_number FROM bus_list");
while ($r = $rst->fetch_assoc()) $ca_cname[$r['bus_id']] = $r['bus_number'].' ('.$r['bus_id'].')';
$ca_ename = array();
$rst = getEtcCostSelect3();
while ($r = $rst->fetch_assoc()) $ca_ename[$r['lvcode2'].$r['lvcode3']] = $r['comment'];
function ca_c($c){ global $ca_cname; return $c == '' ? '차량미배정' : (isset($ca_cname[$c]) ? $ca_cname[$c] : $c); }
function ca_e($c){ global $ca_ename; return isset($ca_ename[$c]) ? $ca_ename[$c] : $c; }

$out = array('events' => array(), 'cars' => array(),
             'car_amt' => 0, 'etc_amt' => 0, 'total' => 0, 'ok_cnt' => 0, 'skip_cnt' => 0, 'saved' => 0);
$ca_now = date('Y-m-d H:i');

foreach ($ca_events as $ev) {
    $pp = explode('|', (string)$ev, 2);
    if (count($pp) != 2 || $pp[0] == '' || $pp[1] == '') continue;
    $g = $pp[0]; $s = $pp[1];

    $row = array('grand_eCode' => $g, 'sub_eCode' => $s, 'ok' => false, 'reason' => '', 'recalc' => false,
                 'car_amt' => 0, 'etc_amt' => 0, 'total' => 0, 'cars' => array(), 'etc' => array());

    // 담당자가 저장한 정산(WAIT·DONE)은 절대 덮어쓰지 않는다. 자동정산(AUTO)은 다시 계산 (저장 함수 안에서도 같은 확인)
    $state = hotelSettleState($g, $s, false, 'car');
    if ($state == 'DONE') {
        $row['reason'] = '담당자 저장 정산 있음';
    } else {
        $row['recalc'] = ($state == 'AUTO');
        $b = buildCarAutoSettle($g, $s, $ca_specs);
        foreach ($b['cars'] as $c) { $c['c_name'] = ca_c($c['c_code']); $row['cars'][] = $c; }
        foreach ($b['etc'] as $e) { $e['c_name'] = ca_c($e['c_code']); $e['etc_name'] = ca_e($e['etc_code']); $row['etc'][] = $e; }
        $row['car_amt'] = $b['car_amt'];
        $row['etc_amt'] = $b['etc_amt'];
        $row['total'] = $b['total'];

        if (count($b['cars']) == 0) {
            $row['reason'] = '차량배정 없음';
        } else if (count($b['missing']) > 0) {
            $row['reason'] = '차량요금 미등록: '.implode(', ', array_unique(array_map('ca_c', $b['missing'])));
        } else {
            $row['ok'] = true;
        }

        if ($row['ok'] && $ca_act == 'save') {
            // 저장 함수가 잠금 안에서 다시 계산 — 그 사이 배정·요금이 바뀌었으면 저장된 금액으로 표시
            $sb = saveCarAutoSettle($g, $s, $ca_specs, '자동정산 '.$ca_now.' ('.$user_dbinfo['userid'].')');
            if ($sb === false) {
                $row['ok'] = false;
                $row['reason'] = hotelSettleState($g, $s, false, 'car') == 'DONE' ? '담당자 저장 정산 있음' : '저장 실패';
            } else {
                $out['saved']++;
                $row['cars'] = $row['etc'] = array();
                foreach ($sb['cars'] as $c) { $c['c_name'] = ca_c($c['c_code']); $row['cars'][] = $c; }
                foreach ($sb['etc'] as $e) { $e['c_name'] = ca_c($e['c_code']); $e['etc_name'] = ca_e($e['etc_code']); $row['etc'][] = $e; }
                $row['car_amt'] = $sb['car_amt'];
                $row['etc_amt'] = $sb['etc_amt'];
                $row['total'] = $sb['total'];
            }
        }
    }

    if ($row['ok']) {
        $out['ok_cnt']++;
        $out['car_amt'] += $row['car_amt'];
        $out['etc_amt'] += $row['etc_amt'];
        // 차량별 합계 (저장 대상 행사만)
        foreach ($row['cars'] as $c) {
            $k = $c['c_code'];
            if (!isset($out['cars'][$k])) $out['cars'][$k] = array('c_name' => $c['c_name'], 'cnt' => 0, 'car_amt' => 0, 'etc_amt' => 0, 'total' => 0);
            $out['cars'][$k]['cnt']++;
            $out['cars'][$k]['car_amt'] += $c['amt'];
        }
        foreach ($row['etc'] as $e) {
            $out['cars'][$e['c_code']]['etc_amt'] += $e['amt'];
        }
    } else {
        $out['skip_cnt']++;
    }
    $out['events'][] = $row;
}

foreach ($out['cars'] as $k => $c) {
    $out['cars'][$k]['car_amt'] = round($c['car_amt'], 2);
    $out['cars'][$k]['etc_amt'] = round($c['etc_amt'], 2);
    $out['cars'][$k]['total'] = round($c['car_amt'] + $c['etc_amt'], 2);
}
$out['cars'] = array_values($out['cars']);
$out['car_amt'] = round($out['car_amt'], 2);
$out['etc_amt'] = round($out['etc_amt'], 2);
$out['total'] = round($out['car_amt'] + $out['etc_amt'], 2);
ca_out($out);
