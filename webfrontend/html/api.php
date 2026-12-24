<?php
/**
 * Müllabfuhr Oberösterreich – öffentliche API für Loxone & Co.
 *
 * Beispiele:
 *   api.php?waste=restabfall&value=days       -> 5
 *   api.php?waste=restabfall&value=date_de    -> 29.12.2026
 *   api.php?waste=restabfall&value=display    -> Restabfall in 5 Tagen (29.12.2026)
 *   api.php?waste=bioabfall&value=date_de&n=2 -> zweiter Termin
 *   api.php?waste=all&value=summary           -> Nächste Abholung: ...
 *   api.php                                   -> vollständiges JSON
 *
 * Die Datei liegt absichtlich unter webfrontend/html (ohne Login), damit der
 * Loxone Miniserver sie per HTTP-Virtuelleneingang abfragen kann.
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);

header('Access-Control-Allow-Origin: *');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

date_default_timezone_set('Europe/Vienna');

$folder = basename(__DIR__);
$defaultDataFile = dirname(__DIR__, 4) . '/data/plugins/' . $folder . '/data.json';
$dataFile = getenv('MUELLABFUHR_DATA_FILE');
if (!$dataFile) {
    $dataFile = $defaultDataFile;
}

function muell_header($contentType)
{
    header('Content-Type: ' . $contentType);
}

function muell_json_response($status, $payload)
{
    http_response_code($status);
    muell_header('application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function muell_text_response($status, $text)
{
    http_response_code($status);
    muell_header('text/plain; charset=utf-8');
    echo $text;
    exit;
}

function muell_load_data($file)
{
    if (!is_readable($file)) {
        return null;
    }
    $raw = file_get_contents($file);
    if ($raw === false) {
        return null;
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['waste_types']) || !is_array($data['waste_types'])) {
        return null;
    }
    return $data;
}

function muell_key($text)
{
    $text = strtolower(trim((string) $text));
    $text = strtr($text, array(
        'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
    ));
    $text = preg_replace('/[^a-z0-9]+/', '', $text);
    return $text;
}

function muell_today($override)
{
    if (is_string($override) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $override)) {
        $parts = explode('-', $override);
        if (count($parts) === 3 && checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
            return $override;
        }
    }
    return date('Y-m-d');
}

function muell_days_text($days)
{
    if ($days === 0) {
        return 'heute';
    }
    if ($days === 1) {
        return 'morgen';
    }
    if ($days > 1) {
        return 'in ' . $days . ' Tagen';
    }
    return 'keine Termine';
}

/**
 * Terminfelder relativ zum heutigen Tag.
 */
function muell_event_fields($isoDate, $today, $name)
{
    static $weekdays = array(
        1 => 'Montag', 2 => 'Dienstag', 3 => 'Mittwoch', 4 => 'Donnerstag',
        5 => 'Freitag', 6 => 'Samstag', 7 => 'Sonntag',
    );
    $tz = new DateTimeZone('Europe/Vienna');
    $target = DateTimeImmutable::createFromFormat('!Y-m-d', $isoDate, $tz);
    $todayDate = DateTimeImmutable::createFromFormat('!Y-m-d', $today, $tz);
    if ($target === false || $todayDate === false) {
        return array(
            'date' => '', 'date_de' => '', 'date_short' => '', 'weekday' => '',
            'days' => -1, 'days_text' => 'keine Termine', 'display' => 'keine Termine',
        );
    }
    $diff = $todayDate->diff($target);
    $days = $diff->invert ? -(int) $diff->days : (int) $diff->days;
    $dateDe = $target->format('d.m.Y');
    $weekday = $weekdays[(int) $target->format('N')];
    $daysText = muell_days_text($days);
    $display = $name . ' ' . $daysText . ' (' . $dateDe . ')';

    return array(
        'date' => $target->format('Y-m-d'),
        'date_de' => $dateDe,
        'date_short' => $target->format('d.m.'),
        'weekday' => $weekday,
        'days' => $days,
        'days_text' => $daysText,
        'display' => $display,
    );
}

function muell_empty_event_fields()
{
    return array(
        'date' => '',
        'date_de' => '',
        'date_short' => '',
        'weekday' => '',
        'days' => -1,
        'days_text' => 'keine Termine',
        'display' => 'keine Termine',
    );
}

/**
 * Ergänzt Waste-Typen um upcoming/next relativ zu heute.
 */
function muell_enrich_payload($data, $today)
{
    $wastes = array();
    $events = array();
    foreach ($data['waste_types'] as $waste) {
        if (!is_array($waste)) {
            continue;
        }
        $name = isset($waste['name']) ? (string) $waste['name'] : '';
        $key = isset($waste['key']) ? (string) $waste['key'] : muell_key($name);
        $dates = array();
        if (isset($waste['dates']) && is_array($waste['dates'])) {
            foreach ($waste['dates'] as $d) {
                if (is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                    $dates[$d] = true;
                }
            }
        }
        $dates = array_keys($dates);
        sort($dates, SORT_STRING);

        $upcoming = array();
        foreach ($dates as $d) {
            if ($d >= $today) {
                $fields = muell_event_fields($d, $today, $name);
                $fields['waste'] = $name;
                $fields['waste_key'] = $key;
                $upcoming[] = $fields;
                $events[] = $fields;
            }
        }

        $availableIntervals = array();
        if (isset($waste['available_intervals']) && is_array($waste['available_intervals'])) {
            foreach ($waste['available_intervals'] as $intervalName) {
                if (is_string($intervalName) && $intervalName !== '') {
                    $availableIntervals[] = $intervalName;
                }
            }
        }
        if (!count($availableIntervals) && isset($waste['interval']) && $waste['interval'] !== '') {
            $availableIntervals[] = (string) $waste['interval'];
        }
        $wastes[] = array(
            'key' => $key,
            'name' => $name,
            'interval' => isset($waste['interval']) ? (string) $waste['interval'] : '',
            'available_intervals' => $availableIntervals,
            'dates' => $dates,
            'next' => count($upcoming) ? $upcoming[0] : null,
            'upcoming' => $upcoming,
        );
    }

    // Events nach Datum sortieren; bei gleichem Datum bleibt die Reihenfolge der Abfallarten erhalten.
    $decorated = array();
    foreach ($events as $i => $event) {
        $decorated[] = array($event['date'], $i, $event);
    }
    usort($decorated, function ($a, $b) {
        $cmp = strcmp($a[0], $b[0]);
        if ($cmp !== 0) {
            return $cmp;
        }
        return $a[1] - $b[1];
    });
    $events = array();
    foreach ($decorated as $item) {
        $events[] = $item[2];
    }

    $next = count($events) ? $events[0] : null;
    if ($next !== null) {
        $summary = 'Nächste Abholung: ' . $next['display'];
    } else {
        $summary = 'Keine Abholtermine verfügbar.';
    }

    $address = isset($data['address']) && is_array($data['address']) ? $data['address'] : array();
    if (!isset($address['display']) && isset($address['street'], $address['city'])) {
        $address['display'] = trim(
            $address['street'] . ' ' . (isset($address['house_number']) ? $address['house_number'] : '')
            . ', ' . $address['city'],
            ' ,'
        );
    }

    $updatedTs = isset($data['updated_ts']) ? (int) $data['updated_ts'] : 0;
    $stale = $updatedTs > 0 && (time() - $updatedTs) > 48 * 3600;

    return array(
        'ok' => true,
        'schema' => 1,
        'today' => $today,
        'updated_at' => isset($data['updated_at']) ? (string) $data['updated_at'] : '',
        'updated_ts' => $updatedTs,
        'stale' => $stale,
        'source' => isset($data['source']) ? (string) $data['source'] : '',
        'address' => $address,
        'waste_types' => $wastes,
        'next' => $next,
        'events' => $events,
        'summary' => $summary,
    );
}

function muell_find_waste($payload, $wanted)
{
    $needle = muell_key($wanted);
    foreach ($payload['waste_types'] as $waste) {
        if (muell_key($waste['key']) === $needle || muell_key($waste['name']) === $needle) {
            return $waste;
        }
    }
    return null;
}

function muell_value_help_waste()
{
    return 'days, days_text, date, date_de, date_short, weekday, display, name, key, interval, count, summary';
}

function muell_value_help_all()
{
    return 'summary, days, date, date_de, weekday, display, next_days, next_date, next_date_de, next_weekday, next_waste, next_waste_key, next_display, count, updated_at, updated_ts, today, address';
}

$today = muell_today(isset($_GET['today']) ? $_GET['today'] : null);
$value = isset($_GET['value']) ? strtolower(trim((string) $_GET['value'])) : '';
$format = isset($_GET['format']) ? strtolower(trim((string) $_GET['format'])) : '';
$wasteParam = isset($_GET['waste']) ? trim((string) $_GET['waste']) : '';
$isAll = ($wasteParam === '' || strtolower($wasteParam) === 'all' || strtolower($wasteParam) === 'alle');

if ($format === '') {
    $format = ($value !== '') ? 'text' : 'json';
}

$data = muell_load_data($dataFile);
if ($data === null) {
    if ($format === 'json') {
        muell_json_response(503, array(
            'ok' => false,
            'error' => 'no data',
            'message' => 'Es sind noch keine Abfuhrtermine vorhanden. Bitte im Plugin die Adresse speichern und aktualisieren.',
        ));
    }
    muell_text_response(503, $value === 'days' || $value === 'next_days' ? '-1' : 'no data');
}

$payload = muell_enrich_payload($data, $today);

if ($format === 'json') {
    if (!$isAll) {
        $waste = muell_find_waste($payload, $wasteParam);
        if ($waste === null) {
            muell_json_response(404, array(
                'ok' => false,
                'error' => 'unknown waste',
                'message' => 'Abfallart "' . $wasteParam . '" nicht gefunden.',
                'available' => array_map(function ($w) { return $w['key']; }, $payload['waste_types']),
            ));
        }
        muell_json_response(200, array(
            'ok' => true,
            'schema' => 1,
            'today' => $today,
            'updated_at' => $payload['updated_at'],
            'updated_ts' => $payload['updated_ts'],
            'stale' => $payload['stale'],
            'source' => $payload['source'],
            'address' => $payload['address'],
            'waste' => $waste,
        ));
    }
    muell_json_response(200, $payload);
}

// Ab hier: text/plain für Loxone-Virtuelleneingänge.
if ($value === '') {
    $value = $isAll ? 'summary' : 'display';
}

$n = isset($_GET['n']) ? (int) $_GET['n'] : 1;
if ($n < 1) {
    $n = 1;
}
if ($n > 100) {
    $n = 100;
}

if ($isAll) {
    $event = null;
    if (isset($payload['events'][$n - 1])) {
        $event = $payload['events'][$n - 1];
    }
    $aliases = array(
        'next_days' => 'days',
        'next_date' => 'date',
        'next_date_de' => 'date_de',
        'next_date_short' => 'date_short',
        'next_weekday' => 'weekday',
        'next_display' => 'display',
        'next_text' => 'display',
    );
    if (isset($aliases[$value])) {
        $value = $aliases[$value];
    }
    switch ($value) {
        case 'summary':
            if ($n === 1) {
                muell_text_response(200, $payload['summary']);
            }
            muell_text_response(200, $event !== null ? 'Nächste Abholung: ' . $event['display'] : 'Keine Abholtermine verfügbar.');
            // no break
        case 'count':
            muell_text_response(200, (string) count($payload['events']));
            // no break
        case 'updated_at':
            muell_text_response(200, $payload['updated_at']);
            // no break
        case 'updated_ts':
            muell_text_response(200, (string) $payload['updated_ts']);
            // no break
        case 'today':
            muell_text_response(200, $payload['today']);
            // no break
        case 'address':
            muell_text_response(200, isset($payload['address']['display']) ? $payload['address']['display'] : '');
            // no break
        case 'next_waste':
        case 'waste':
            muell_text_response(200, $event !== null ? $event['waste'] : 'keine Termine');
            // no break
        case 'next_waste_key':
        case 'waste_key':
        case 'key':
            muell_text_response(200, $event !== null ? $event['waste_key'] : '');
            // no break
        case 'days':
        case 'days_text':
        case 'date':
        case 'date_de':
        case 'date_short':
        case 'weekday':
        case 'display':
            if ($event === null) {
                $empty = muell_empty_event_fields();
                muell_text_response(200, (string) $empty[$value]);
            }
            muell_text_response(200, (string) $event[$value]);
            // no break
        default:
            muell_text_response(400, 'unknown value "' . $value . '". supported: ' . muell_value_help_all());
    }
}

$waste = muell_find_waste($payload, $wasteParam);
if ($waste === null) {
    muell_text_response(404, 'unknown waste "' . $wasteParam . '". available: ' . implode(', ', array_map(function ($w) { return $w['key']; }, $payload['waste_types'])));
}

$aliases = array(
    'next_days' => 'days',
    'next_date' => 'date',
    'next_date_de' => 'date_de',
    'next_date_short' => 'date_short',
    'next_weekday' => 'weekday',
    'next_display' => 'display',
    'next_text' => 'display',
);
if (isset($aliases[$value])) {
    $value = $aliases[$value];
}

$event = isset($waste['upcoming'][$n - 1]) ? $waste['upcoming'][$n - 1] : null;
$empty = muell_empty_event_fields();

switch ($value) {
    case 'name':
        muell_text_response(200, $waste['name']);
        // no break
    case 'key':
    case 'waste_key':
        muell_text_response(200, $waste['key']);
        // no break
    case 'interval':
        muell_text_response(200, $waste['interval']);
        // no break
    case 'count':
        muell_text_response(200, (string) count($waste['upcoming']));
        // no break
    case 'summary':
        if ($event === null) {
            muell_text_response(200, 'Keine Termine für ' . $waste['name'] . ' verfügbar.');
        }
        if ($n === 1) {
            muell_text_response(200, 'Nächste Abholung: ' . $event['display']);
        }
        muell_text_response(200, $waste['name'] . ' am ' . $event['date_de']);
        // no break
    case 'days':
    case 'days_text':
    case 'date':
    case 'date_de':
    case 'date_short':
    case 'weekday':
    case 'display':
        if ($event === null) {
            muell_text_response(200, (string) $empty[$value]);
        }
        muell_text_response(200, (string) $event[$value]);
        // no break
    default:
        muell_text_response(400, 'unknown value "' . $value . '". supported: ' . muell_value_help_waste());
}
