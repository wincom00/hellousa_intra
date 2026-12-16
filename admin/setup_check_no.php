<?php
// 1회용: 가이드정산등록 '확인 완료'(체크나감) 때 체크번호를 저장할 tour_guide.check_no 컬럼 추가.
// 한 체크로 여러 행사가 나가면 그 행사들에 같은 번호가 들어간다. 컬럼이 없으면 guide_settle.php 는 예전처럼(번호 없이) 동작한다.
// CLI 전용 (웹에서 링크 한 번으로 스키마가 바뀌지 않게). 서버에 올리지 않는다.
//   php setup_check_no.php        (확인만)
//   php setup_check_no.php run    (실행)
// 여러 번 실행해도 이미 있으면 건너뛴다. 되돌리기: ALTER TABLE tour_guide DROP COLUMN check_no;
if (PHP_SAPI !== 'cli') { header('HTTP/1.1 404 Not Found'); exit; }
chdir(__DIR__.'/include');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
include_once 'dbconn.php';
$run = (isset($argv[1]) && $argv[1] === 'run');

echo "DB: ".$db_name."\n";
$q = $dbConn->query("SHOW COLUMNS FROM tour_guide LIKE 'check_no'");
if (!$q) exit("확인 실패: ".$dbConn->error."\n");
$has = $q->num_rows === 1;
echo "tour_guide.check_no: ".($has ? '이미 있음' : '없음 → 추가')."\n";
if ($has) exit("할 일 없음.\n");
if (!$run) exit("\n확인 후 'php setup_check_no.php run' 으로 실행하세요.\n");
if (!$dbConn->query("ALTER TABLE tour_guide ADD COLUMN check_no VARCHAR(30) NULL AFTER check_date")) {
	exit("실패: ".$dbConn->error."\n");
}
echo "완료.\n";
