<?php
    if (session_status() == PHP_SESSION_NONE) {
        session_start(); // guide_settle.php 가 넣어 둔 요청 토큰 확인용
    }
    // inc_base 의 extract() 가 요청값으로 $_SESSION 을 덮을 수 있으므로 토큰은 include 전에 상수로 잡고,
    // 세션은 여기서 닫아 덮인 값이 저장되지 않게 한다 (이 파일은 세션에 쓰지 않는다)
    define('GS_CHK_TOKEN', (isset($_SESSION['gs_chk_token']) && is_string($_SESSION['gs_chk_token'])) ? $_SESSION['gs_chk_token'] : '');
    session_write_close();
    include("include/inc_base.php");

    header("Content-Type: application/json");

    // 가이드정산등록(guide_settle.php) '확인 완료' — 한 건(seq_no) 또는 여러 건(seq_nos = "1,2,3") 을 tour_guide 에 체크한다.
    // 여러 건은 배열 대신 쉼표 문자열로 받는다 (PHP max_input_vars 1000 개 제한에 안 걸리게).
    // 한 체크로 나간 행사들에는 같은 체크번호(tour_guide.check_no)를 남긴다 — 컬럼은 setup_check_no.php 로 추가, 없으면 번호 없이 예전처럼.

    function update_check_fail($msg) {
        echo json_encode(array('status' => 'error', 'message' => $msg));
        exit;
    }
    function update_check_query($sql) {
        global $dbConn;
        try {
            return $dbConn->query($sql);
        } catch (Exception $e) { // PHP 8.1+ mysqli 는 오류 시 예외
            return false;
        }
    }

    // 로그인 + 가이드정산등록 메뉴(6-2-10) 권한. 쿠키의 비밀번호도 DB 와 맞아야 한다 (setup_*.php 와 같은 확인 — 위조 쿠키 차단)
    if (empty($user_dbinfo['userid']) || !isset($user_info['user_pw'])
        || !hash_equals((string)$user_dbinfo['passwd'], (string)$user_info['user_pw']) || !hasMenuAccess(6, 2, 10)) {
        update_check_fail('권한이 없습니다. 다시 로그인하세요.');
    }
    // 요청 위조 방지: guide_settle.php 화면에서 받은 토큰만 인정
    $gsToken = isset($_POST['gs_token']) ? $_POST['gs_token'] : '';
    if (GS_CHK_TOKEN === '' || !is_string($gsToken) || !hash_equals(GS_CHK_TOKEN, $gsToken)) {
        update_check_fail('화면이 오래되었습니다. 새로고침 후 다시 시도하세요.');
    }

    $raw = isset($_POST['seq_nos']) ? $_POST['seq_nos'] : (isset($_POST['seq_no']) ? $_POST['seq_no'] : '');
    $ids = array();
    if (is_string($raw) || is_int($raw)) {
        foreach (explode(',', (string)$raw) as $v) {
            $v = trim($v);
            if (!preg_match('/\A[0-9]+\z/', $v)) update_check_fail('Invalid request: bad seq_no.'); // 하나라도 잘못되면 전체 거부
            $ids[(int)$v] = (int)$v;
        }
    }
    if (!$ids) {
        update_check_fail('Invalid request: seq_no not provided.');
    }
    $idIn = implode(',', $ids);

    // 요청한 행 중 실제로 있는 행 수 (없는 행과 '이미 확인됨'을 구분해 알려 주려고)
    $rstCnt = update_check_query("SELECT COUNT(*) AS cnt FROM tour_guide WHERE seq_no IN ($idIn)");
    if (!$rstCnt) {
        error_log('update_check.php count failed: '.$dbConn->error);
        update_check_fail('Database read failed.');
    }
    $cntRow = $rstCnt->fetch_assoc();
    $found = (int)$cntRow['cnt'];

    // 정산 미등록 행사는 확인 완료 불가 (guide_settle.php 와 같은 getGuideStatus 기준). 하나라도 있으면 전체 거부
    $rstSt = update_check_query("SELECT grand_eCode, sub_eCode FROM tour_guide WHERE seq_no IN ($idIn) AND (check_out IS NULL OR check_out <> 'V')");
    if (!$rstSt) update_check_fail('Database read failed.');
    $unreg = 0;
    while ($stRow = $rstSt->fetch_assoc()) {
        if (strip_tags(getGuideStatus($stRow['grand_eCode'], $stRow['sub_eCode'])) === '미등록') $unreg++;
    }
    if ($unreg > 0) {
        update_check_fail($unreg.'건이 정산 미등록 상태입니다. 정산등록 후 확인 완료할 수 있습니다.');
    }

    // 체크번호 컬럼이 있으면 번호 필수 (확인 실패를 '컬럼 없음'으로 보고 번호 없이 저장하지 않게)
    $cnQ = update_check_query("SHOW COLUMNS FROM tour_guide LIKE 'check_no'");
    if (!$cnQ) update_check_fail('Database read failed.');
    $hasCheckNo = $cnQ->num_rows === 1;
    $checkNo = (isset($_POST['check_no']) && is_string($_POST['check_no'])) ? trim($_POST['check_no']) : '';
    if ($hasCheckNo && !preg_match('/\A[0-9A-Za-z#\- ]{1,30}\z/', $checkNo)) {
        update_check_fail('체크번호를 입력하세요. (숫자·영문·-·# 30자 이내)');
    }

    // 현재 날짜 (YYYY-MM-DD)
    $currentDate = date("Y-m-d");

    // 이미 체크된 행은 처음 체크한 날짜·번호를 유지한다
    $rst = update_check_query("
        UPDATE tour_guide
           SET check_out = 'V',
               check_date = '".$currentDate."'".($hasCheckNo ? ",
               check_no = '".$dbConn->real_escape_string($checkNo)."'" : "")."
         WHERE seq_no IN ($idIn)
           AND (check_out IS NULL OR check_out <> 'V')
    ");
    if (!$rst) {
        error_log('update_check.php failed: '.$dbConn->error);
        update_check_fail('Database update failed.');
    }

    echo json_encode(array(
        'status'     => 'success',
        'check_date' => $currentDate,
        'requested'  => count($ids),
        'found'      => $found,
        'updated'    => $dbConn->affected_rows,
    ));
    exit;
