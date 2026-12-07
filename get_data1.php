<?php
// get_data.php - READ-ONLY live data feed for MyDashboard.
// Only runs SELECT queries. Works on PHP 5.5+ (original XAMPP 5.5.24) and newer.

// ================= SETTINGS: edit only this block =================
$DB_HOST        = 'localhost';
   $DB_USER = 'viewer';
   $DB_PASS = 'MyPass123';
$DB_NAME        = 'b_counter';             
$COUNTER_PREFIX = '';                    
$LOOKBACK_ROWS  = 500;                    
$CACHE_SECONDS  = 2;                        // many viewers share one database read

// Which counter_detail column feeds each dashboard column.
// If a number looks wrong, change ONLY the column name on the right.
$MAP = array(
    'reading'   => 'C_Count',
    'totalizer' => 'T_Count',
    'target'    => 'S_Count'                // UNCONFIRMED: was 0 in the snapshot rows
);
// ===================================================================

ini_set('display_errors', '0');             // never print errors (they could reveal the password)
mysqli_report(MYSQLI_REPORT_OFF);           // newer PHP throws on DB errors; keep old quiet behaviour
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Diagnostic mode: only works when opened ON the server itself (localhost).
// Example: http://localhost:8080/mydashboard/get_data.php?raw=1
$raw = isset($_GET['raw']) && in_array($_SERVER['REMOTE_ADDR'], array('127.0.0.1', '::1'));

function fld($row, $key) {
    return isset($row[$key]) ? $row[$key] : '';
}

// --- Serve a very fresh cached copy if one exists (protects the live database) ---
$cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mydashboard_cache.json';
if (!$raw && is_file($cacheFile) && (time() - filemtime($cacheFile)) < $CACHE_SECONDS) {
    readfile($cacheFile);
    exit;
}

// --- Connect ---
$db = @new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($db->connect_errno) {
    http_response_code(500);
    echo json_encode(array('error' => 'db_connect_failed'));
    exit;
}
$db->set_charset('utf8');

// --- COUNTERS: newest row per counter from counter_detail ---
$limit = (int)$LOOKBACK_ROWS;
$res = $db->query("SELECT * FROM `counter_detail` ORDER BY `id` DESC LIMIT " . $limit);

$latest  = array();
$rawRows = array();
if ($res) {
    while ($row = $res->fetch_assoc()) {
        if ($raw && count($rawRows) < 30) {
            $rawRows[] = $row;
        }
        $no = trim(fld($row, 'Counter_No'));
        if ($COUNTER_PREFIX !== '' && strpos($no, $COUNTER_PREFIX) !== 0) {
            continue;
        }
        if (!isset($latest[$no])) {          // newest-first, so the first one seen is the latest
            $latest[$no] = $row;
        }
    }
    $res->free();
}

if ($raw) {                                  // show unmapped rows so columns can be compared
    echo json_encode(array('raw_rows' => $rawRows));
    $db->close();
    exit;
}

ksort($latest);

$counters = array();
foreach ($latest as $no => $r) {
    $counters[] = array(
        'no'          => $no,
        'reading'     => (int)fld($r, $MAP['reading']),
        'totalizer'   => (int)fld($r, $MAP['totalizer']),
        'target'      => (int)fld($r, $MAP['target']),
        'status'      => trim(fld($r, 'Status')),
        'rack'        => trim(fld($r, 'Rack_No')),
        'campaign'    => trim(fld($r, 'Campain_No')),
        'destination' => trim(fld($r, 'Desti')),
        'truck'       => trim(fld($r, 'Truck_no')),
        'product'     => trim(fld($r, 'Product')),
        'updated'     => fld($r, 'Date') . ' ' . fld($r, 'Time')
    );
}

// --- TRUCK QUEUE ---
// Not filled yet: Token / Start / End are not in counter_detail, sheetsum, slavedisplay or wsheet.
$trucks = array();

$db->close();

$json = json_encode(array(
    'counters'    => $counters,
    'trucks'      => $trucks,
    'server_time' => date('H:i:s')
));

@file_put_contents($cacheFile, $json, LOCK_EX);
echo $json;
