<?php
// 차량정산 저장 — car_cal2.php 에서 AJAX 호출 (hotel_save.php 와 같은 규칙, 예전 cal_save.php 대체)
//   mode=save        : 담당자 저장 → 정산대기(WAIT). 자동정산이 덮어쓰지 않음
//   mode=confirm     : 현재 입력 내용을 저장하고 정산확인(DONE)
//   mode=delete_hotel / delete_etc : 차량·기타비용 행 삭제 후 합계 다시 계산 (정산대기)
if (session_status() === PHP_SESSION_NONE) session_start();
include 'include/inc_base.php';
header('Content-Type: text/plain; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') exit('0/잘못된 요청입니다.');
if (empty($_COOKIE['MEMLOGIN_ADMIN_HELLO']) || empty($user_dbinfo['userid']) || !(hasMenuAccess(6, 1, 15) || hasMenuAccess(6, 1, 10))) {
    exit('0/차량정산 권한이 없습니다. 다시 로그인하세요.');
}
if (empty($_SESSION['car_settle_csrf']) || !isset($_POST['csrf_token']) || !is_string($_POST['csrf_token'])
    || !hash_equals($_SESSION['car_settle_csrf'], $_POST['csrf_token'])) {
    exit('0/화면을 새로고침한 뒤 다시 시도하세요.');
}

function carSaveText($value) {
    global $dbConn;
    if (!is_scalar($value) && $value !== null) throw new RuntimeException('입력값을 확인하세요.');
    return $dbConn->real_escape_string((string)$value);
}
function carSaveNumber($value) {
    if (!is_scalar($value) || !is_numeric($value) || !is_finite((float)$value)) {
        throw new RuntimeException('단가, 수량, 금액을 숫자로 입력하세요.');
    }
    return carSaveText($value);
}
function carSaveId($value) {
    if ($value === '') return 0;
    if (!is_scalar($value) || !ctype_digit((string)$value)) throw new RuntimeException('잘못된 정산 번호입니다.');
    return (int)$value;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$carSaveStarted = false;
try {
    $mode = isset($_POST['mode']) ? $_POST['mode'] : '';
    if (!in_array($mode, array('save', 'confirm', 'delete_hotel', 'delete_etc'), true)) {
        throw new RuntimeException('잘못된 요청입니다.');
    }
    $deleting = ($mode === 'delete_hotel' || $mode === 'delete_etc');
    $gIn = isset($_POST[$deleting ? 'grandcode' : 'grand_eCode']) ? $_POST[$deleting ? 'grandcode' : 'grand_eCode'] : '';
    $sIn = isset($_POST[$deleting ? 'subcode' : 'sub_eCode']) ? $_POST[$deleting ? 'subcode' : 'sub_eCode'] : '';
    $g = carSaveText($gIn);
    $s = carSaveText($sIn);
    if ($g === '' || $s === '') throw new RuntimeException('행사코드가 없습니다.');
    $scope = "grand_eCode='$g' AND sub_eCode='$s'";
    $sumId = carSaveId(isset($_POST['hotel_sumseq']) ? $_POST['hotel_sumseq'] : '');

    $dbConn->begin_transaction();
    $carSaveStarted = true;
    // 자동정산(saveCarAutoSettle)과 같은 행사 잠금
    $event = $dbConn->query("SELECT seq_no FROM tour_guide WHERE $scope LIMIT 1 FOR UPDATE")->fetch_assoc();
    if (!$event) throw new RuntimeException('행사를 찾을 수 없습니다.');
    $sum = $dbConn->query("SELECT * FROM car_settlesum WHERE $scope ORDER BY seq_no DESC LIMIT 1 FOR UPDATE")->fetch_assoc();
    if ($sumId !== ($sum ? (int)$sum['seq_no'] : 0)) {
        throw new RuntimeException('정산 자료가 변경되었습니다. 새로고침 후 다시 확인하세요.');
    }
    // 합계 번호가 같아도 화면을 연 뒤 다른 직원·자동정산이 금액·상태를 바꿨으면 거부 (잠금 후 다시 계산한 버전과 비교)
    if (!isset($_POST['settle_ver']) || !is_string($_POST['settle_ver'])
        || !hash_equals(hotelSettleVersion((string)$gIn, (string)$sIn, 'car'), $_POST['settle_ver'])) {
        throw new RuntimeException('다른 사용자가 정산 자료를 수정했습니다. 새로고침 후 다시 확인하세요.');
    }
    if ($mode === 'confirm' && (!$sum || !in_array($sum['status'], array('AUTO', 'WAIT'), true))) {
        throw new RuntimeException('정산대기 건만 확인할 수 있습니다.');
    }

    if ($deleting) {
        $id = carSaveId(isset($_POST['seqno']) ? $_POST['seqno'] : '');
        $table = $mode === 'delete_hotel' ? 'car_settle' : 'car_settleetc';
        $dbConn->query("DELETE FROM $table WHERE seq_no=$id AND $scope");
        if ($dbConn->affected_rows !== 1) throw new RuntimeException('삭제할 정산 자료가 없습니다.');
        $baseRate = carSaveText($sum ? $sum['base_rate'] : '');
        $memo = carSaveText($sum ? $sum['memo'] : '');
    } else {
        $fields = array('hotelSelect', 'hotelRateRm', 'hotelCost', 'hotel_seq',
            'hotelSelect_etc', 'etcCostSelect', 'etcRate', 'etcCount', 'etcAmount', 'etc_seq');
        foreach ($fields as $field) {
            if (!isset($_POST[$field])) $_POST[$field] = array();
            if (!is_array($_POST[$field])) throw new RuntimeException('정산 항목을 확인하세요.');
        }
        foreach ($_POST['hotelSelect'] as $key => $value) {
            $c = carSaveText($value);
            $id = carSaveId(isset($_POST['hotel_seq'][$key]) ? $_POST['hotel_seq'][$key] : '');
            if ($c === '') throw new RuntimeException('차량을 선택하세요.');
            $rate = isset($_POST['hotelRateRm'][$key]) ? $_POST['hotelRateRm'][$key] : '';
            $rate = $rate === '' ? '' : carSaveNumber($rate);   // RATE 는 예전처럼 비워둘 수 있음 (차량비가 실제 금액)
            $amt = carSaveNumber(isset($_POST['hotelCost'][$key]) ? $_POST['hotelCost'][$key] : '');
            if ($id > 0) {
                if (!$dbConn->query("SELECT seq_no FROM car_settle WHERE seq_no=$id AND $scope FOR UPDATE")->fetch_assoc()) {
                    throw new RuntimeException('차량 항목이 변경되었습니다. 새로고침 후 다시 시도하세요.');
                }
                $dbConn->query("UPDATE car_settle SET c_code='$c', rate_rm='$rate', bus_amt='$amt' WHERE seq_no=$id AND $scope");
            } else {
                $dbConn->query("INSERT INTO car_settle (grand_eCode, sub_eCode, c_code, rate_rm, bus_cnt, bus_amt, wdate)
                    VALUES ('$g', '$s', '$c', '$rate', '', '$amt', now())");
            }
        }
        foreach ($_POST['etcCostSelect'] as $key => $value) {
            $ec = carSaveText($value);
            $c = carSaveText(isset($_POST['hotelSelect_etc'][$key]) ? $_POST['hotelSelect_etc'][$key] : '');
            $id = carSaveId(isset($_POST['etc_seq'][$key]) ? $_POST['etc_seq'][$key] : '');
            $rate = isset($_POST['etcRate'][$key]) ? $_POST['etcRate'][$key] : '';
            $cnt = isset($_POST['etcCount'][$key]) ? $_POST['etcCount'][$key] : '';
            $amt = isset($_POST['etcAmount'][$key]) ? $_POST['etcAmount'][$key] : '';
            // 항목·금액 없는 빈 기타비용 행은 건너뛴다 (화면 기본 빈 행 — 차량은 미리 선택돼 있어도 무시)
            if ($ec === ''
                && ($rate === '' || (is_numeric($rate) && (float)$rate == 0))
                && ($cnt === '' || (is_numeric($cnt) && (float)$cnt == 0))
                && ($amt === '' || (is_numeric($amt) && (float)$amt == 0))) continue;
            if ($ec === '') throw new RuntimeException('기타비용 항목을 선택하세요.');
            $rate = $rate === '' ? '' : carSaveNumber($rate);
            $cnt = $cnt === '' ? '' : carSaveNumber($cnt);
            $amt = carSaveNumber($amt);
            if ($id > 0) {
                if (!$dbConn->query("SELECT seq_no FROM car_settleetc WHERE seq_no=$id AND $scope FOR UPDATE")->fetch_assoc()) {
                    throw new RuntimeException('기타비용 항목이 변경되었습니다. 새로고침 후 다시 시도하세요.');
                }
                $dbConn->query("UPDATE car_settleetc SET etc_code='$ec', rate='$rate', cnt='$cnt', etc_amt='$amt', c_code='$c' WHERE seq_no=$id AND $scope");
            } else {
                $dbConn->query("INSERT INTO car_settleetc (grand_eCode, sub_eCode, etc_code, rate, cnt, etc_amt, c_code, wdate)
                    VALUES ('$g', '$s', '$ec', '$rate', '$cnt', '$amt', '$c', now())");
            }
        }
        $baseRate = carSaveText(isset($_POST['m_rate_h']) ? $_POST['m_rate_h'] : '');
        $memo = carSaveText(isset($_POST['memo']) ? $_POST['memo'] : '');
    }

    $total = $dbConn->query("SELECT
        (SELECT IFNULL(SUM(bus_amt),0) FROM car_settle WHERE $scope)
        + (SELECT IFNULL(SUM(etc_amt),0) FROM car_settleetc WHERE $scope) AS amt")->fetch_assoc();
    $amount = carSaveNumber($total['amt']);
    // 담당자 저장(WAIT)은 자동 재계산에서 보호하고, 정산확인을 눌렀을 때만 확정한다.
    $status = $mode === 'confirm' ? 'DONE' : 'WAIT';
    if ($sum) {
        $dbConn->query("UPDATE car_settlesum SET base_rate='$baseRate', real_amt='$amount', memo='$memo', status='$status'
            WHERE seq_no=$sumId AND $scope");
    } else {
        $dbConn->query("INSERT INTO car_settlesum (grand_eCode, sub_eCode, base_rate, real_amt, memo, status, wdate)
            VALUES ('$g', '$s', '$baseRate', '$amount', '$memo', '$status', now())");
    }
    $dbConn->commit();
    echo '1/';
} catch (Throwable $e) {
    if ($carSaveStarted) $dbConn->rollback();
    echo '0/'.($e instanceof mysqli_sql_exception ? '저장에 실패했습니다. 다시 시도하세요.' : $e->getMessage());
}
