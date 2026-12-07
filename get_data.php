<?php
// get_data.php - READ-ONLY live data feed for MyDashboard.
// One entry per counter (TLM-01, TLM-02 ...) with reading, totalizer, target, token, truck no
// and whether a loading session is running (START greyed / END active on the real screen).
// Only runs SELECT queries and reads no user input. Works on PHP 5.5+ and newer.
// Works the same on the static snapshot (laptop) and on the live database (original PC).

// ================= SETTINGS: edit only this block =================
$DB_HOST        = 'localhost';
$DB_USER        = 'viewer';                 // read-only MySQL user (SELECT only)
$DB_PASS        = 'MyPass123';
$DB_NAME        = 'b_counter';              // database name on THIS computer
$COUNTER_PREFIX = '';                   // only TLM-xx counters; use '' to show every counter
$LOOKBACK_ROWS  = 500;                      // newest counter_detail rows scanned
$SESSION_ROWS   = 200;                      // newest sheetsum rows scanned
$CACHE_SECONDS  = 2;                        // many viewers share one database read

// Which counter_detail column feeds each screen column.
// Confirmed by the original report page: reading, totalizer, target.
// UNCONFIRMED (check on the live PC with ?raw=1): letter, token, truck.
$MAP = array(
    'reading'   => 'C_Count',
    'totalizer' => 'T_Count',
    'target'    => 'S_Count',
    'letter'    => 'Status',                // the R / Z / S letter between the two tables
    'token'     => 'Rack_No',               // could instead be 'Campain_No'
    'truck'     => 'Truck_no'
);
// ===================================================================

ini_set('display_errors', '0');             // never print errors (they could reveal the password)
mysqli_report(MYSQLI_REPORT_OFF);           // newer PHP throws on DB errors; keep quiet behaviour
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Diagnostic modes, only when opened ON the server itself via http://localhost...
//   get_data.php?raw=1  -> newest raw counter_detail rows
//   get_data.php?raw=2  -> newest raw sheetsum rows
$rawMode = '';
if (isset($_GET['raw']) && in_array($_SERVER['REMOTE_ADDR'], array('127.0.0.1', '::1'))) {
    $rawMode = (string)$_GET['raw'];
}

// ---------- helpers ----------
function fld($row, $key) {
    return isset($row[$key]) ? $row[$key] : '';
}

function first_of($row, $keys) {            // first non-empty value among several possible column names
    foreach ($keys as $k) {
        if (isset($row[$k]) && trim($row[$k]) !== '') {
            return trim($row[$k]);
        }
    }
    return '';
}

function newest_rows($db, $table, $limit) { // newest rows first; key column is `id` or (older schema) `Sr`
    $limit = (int)$limit;
    $cols  = array('id', 'Sr');
    foreach ($cols as $col) {
        $res = $db->query("SELECT * FROM `" . $table . "` ORDER BY `" . $col . "` DESC LIMIT " . $limit);
        if ($res) {
            return $res;
        }
    }
    return $db->query("SELECT * FROM `" . $table . "` LIMIT " . $limit);
}

function clean_dt($date, $time) {           // "" instead of "0000-00-00 00:00:00"
    $date = trim($date);
    if ($date === '' || strpos($date, '0000') === 0) {
        return '';
    }
    return $date . ' ' . trim($time);
}

// ---------- serve a very fresh cached copy if one exists (protects the live database) ----------
$cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mydashboard_cache.json';
if ($rawMode === '' && is_file($cacheFile) && (time() - filemtime($cacheFile)) < $CACHE_SECONDS) {
    readfile($cacheFile);
    exit;
}

// ---------- connect ----------
$db = @new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($db->connect_errno) {
    http_response_code(500);
    echo json_encode(array('error' => 'db_connect_failed'));
    exit;
}
$db->set_charset('utf8');

// ---------- newest counter_detail row per counter ----------
$latest  = array();
$rawRows = array();
$res = newest_rows($db, 'counter_detail', $LOOKBACK_ROWS);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        if ($rawMode === '1' && count($rawRows) < 30) {
            $rawRows[] = $row;
        }
        $no = trim(fld($row, 'Counter_No'));
        if ($COUNTER_PREFIX !== '' && strpos($no, $COUNTER_PREFIX) !== 0) {
            continue;
        }
        if (!isset($latest[$no])) {         // newest-first, so the first one seen is the latest
            $latest[$no] = $row;
        }
    }
    $res->free();
}
ksort($latest);

// ---------- newest sheetsum (loading session) row per counter ----------
// Status S = started (loading), E = ended. Rack_No is printed as "Truck No" in the original report.
$sessions = array();
$rawRows2 = array();
$res = newest_rows($db, 'sheetsum', $SESSION_ROWS);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        if ($rawMode === '2' && count($rawRows2) < 30) {
            $rawRows2[] = $row;
        }
        $cno = trim(fld($row, 'Counter_No'));
        if ($COUNTER_PREFIX !== '' && strpos($cno, $COUNTER_PREFIX) !== 0) {
            continue;
        }
        if (!isset($sessions[$cno])) {
            $sessions[$cno] = $row;
        }
    }
    $res->free();
}

$db->close();

// Diagnostic output (localhost only)
if ($rawMode === '1') {
    echo json_encode(array('raw_counter_detail' => $rawRows));
    exit;
}
if ($rawMode === '2') {
    echo json_encode(array('raw_sheetsum' => $rawRows2));
    exit;
}

// ---------- build the answer: one counter entry + one truck entry per counter ----------
$counters     = array();
$trucks       = array();
$runningCount = 0;

foreach ($latest as $no => $r) {
    $sess       = isset($sessions[$no]) ? $sessions[$no] : null;
    $sessStatus = $sess ? strtoupper(trim(fld($sess, 'Status'))) : '';

    // running = the counter has an open loading session (START greyed, END active on the real screen)
    if ($sessStatus !== '') {
        $running = ($sessStatus === 'S');
    } else {
        $running = (strtoupper(trim(fld($r, 'Status'))) === 'S');
    }
    if ($running) {
        $runningCount++;
    }

    $token = trim(fld($r, $MAP['token']));
    if ($token === '' && $sess) {
        $token = first_of($sess, array('Rack_No', 'RackNo'));
    }
    $truck = trim(fld($r, $MAP['truck']));

    $counters[] = array(
        'no'          => $no,
        'reading'     => (int)fld($r, $MAP['reading']),
        'totalizer'   => (int)fld($r, $MAP['totalizer']),
        'target'      => (int)fld($r, $MAP['target']),
        'status'      => trim(fld($r, $MAP['letter'])),
        'token'       => $token,
        'truck'       => $truck,
        'running'     => $running,
        'rack'        => trim(fld($r, 'Rack_No')),
        'campaign'    => trim(fld($r, 'Campain_No')),
        'destination' => trim(fld($r, 'Desti')),
        'product'     => trim(fld($r, 'Product')),
        'updated'     => fld($r, 'Date') . ' ' . fld($r, 'Time')
    );

    // same order as $counters, so row N of the right-hand table belongs to row N of the left-hand one
    $trucks[] = array(
        'counter'   => $no,
        'truck'     => $truck,
        'token'     => $token,
        'running'   => $running,
        'can_start' => !$running,
        'can_end'   => $running,
        'start'     => $sess ? clean_dt(fld($sess, 'Date'), fld($sess, 'Time')) : '',
        'end'       => ($sess && !$running) ? clean_dt(fld($sess, 'EDate'), fld($sess, 'ETime')) : ''
    );
}

$json = json_encode(array(
    'counters'      => $counters,
    'trucks'        => $trucks,
    'truck_summary' => array('running' => $runningCount, 'total' => count($counters)),
    'server_time'   => date('H:i:s')
));

@file_put_contents($cacheFile, $json, LOCK_EX);
echo $json;
