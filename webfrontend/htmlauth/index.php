<?php
/**
 * Müllabfuhr Oberösterreich – LoxBerry Plugin-Oberfläche
 */

require_once "loxberry_system.php";
require_once "loxberry_web.php";

date_default_timezone_set('Europe/Vienna');

$version = LBSystem::pluginversion();

// Oberflächentexte in der in LoxBerry eingestellten Sprache laden
// (language_de.ini / language_en.ini, Englisch dient als Fallback).
$L = LBSystem::readlanguage("language.ini");

$configFile = $lbpconfigdir . '/config.json';
$dataFile = $lbpdatadir . '/data.json';
$statusFile = $lbpdatadir . '/status.json';
$logFile = $lbplogdir . '/update.log';
$updateScript = $lbpbindir . '/update.py';

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function mr_districts()
{
    return array(
        'Braunau am Inn' => 'Braunau am Inn',
        'Eferding' => 'Eferding',
        'Freistadt' => 'Freistadt',
        'Gmunden' => 'Gmunden',
        'Grieskirchen' => 'Grieskirchen',
        'Kirchdorf an der Krems' => 'Kirchdorf an der Krems',
        'Linz' => 'Linz (eigene Seite)',
        'Linz-Land' => 'Linz-Land',
        'Perg' => 'Perg',
        'Ried im Innkreis' => 'Ried im Innkreis',
        'Rohrbach' => 'Rohrbach',
        'Schärding' => 'Schärding',
        'Steyr-Land' => 'Steyr-Land',
        'Steyr' => 'Steyr (eigene Seite)',
        'Urfahr-Umgebung' => 'Urfahr-Umgebung',
        'Vöcklabruck' => 'Vöcklabruck',
        'Wels' => 'Wels',
        'Wels-Land' => 'Wels-Land',
    );
}

function default_config()
{
    return array(
        'district' => '',
        'city' => '',
        'street' => '',
        'house_number' => '',
    );
}

function load_json_file($file)
{
    if (!is_readable($file)) {
        return null;
    }
    $raw = file_get_contents($file);
    if ($raw === false) {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

function save_json_file($file, $data)
{
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        return false;
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false) {
        return false;
    }
    $tmp = $file . '.tmp.' . getmypid();
    if (@file_put_contents($tmp, $json . "\n") === false) {
        return false;
    }
    @chmod($tmp, 0644);
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function run_updater($script)
{
    @set_time_limit(120);
    $python = '/usr/bin/python3';
    if (!is_executable($python)) {
        $python = 'python3';
    }
    $cmd = escapeshellarg($python) . ' ' . escapeshellarg($script) . ' 2>&1';
    $output = array();
    $rc = 0;
    @exec($cmd, $output, $rc);
    return array($rc, implode("\n", $output));
}

function muell_key($text)
{
    $text = strtolower(trim((string) $text));
    $text = strtr($text, array('ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'));
    return preg_replace('/[^a-z0-9]+/', '', $text);
}

function ui_days_text($days)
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
    return '';
}

function ui_event_fields($isoDate, $today, $name)
{
    static $weekdays = array(
        1 => 'Montag', 2 => 'Dienstag', 3 => 'Mittwoch', 4 => 'Donnerstag',
        5 => 'Freitag', 6 => 'Samstag', 7 => 'Sonntag',
    );
    $tz = new DateTimeZone('Europe/Vienna');
    $target = DateTimeImmutable::createFromFormat('!Y-m-d', $isoDate, $tz);
    $todayDate = DateTimeImmutable::createFromFormat('!Y-m-d', $today, $tz);
    if ($target === false || $todayDate === false) {
        return array('date' => $isoDate, 'date_de' => $isoDate, 'days' => -1, 'weekday' => '', 'days_text' => '', 'display' => $name);
    }
    $diff = $todayDate->diff($target);
    $days = $diff->invert ? -(int) $diff->days : (int) $diff->days;
    $dateDe = $target->format('d.m.Y');
    $daysText = ui_days_text($days);
    $display = $name . ($daysText !== '' ? ' ' . $daysText : '') . ' (' . $dateDe . ')';
    return array(
        'date' => $target->format('Y-m-d'),
        'date_de' => $dateDe,
        'date_short' => $target->format('d.m.'),
        'weekday' => $weekdays[(int) $target->format('N')] ?? '',
        'days' => $days,
        'days_text' => $daysText,
        'display' => $display,
    );
}

function build_view($data, $today)
{
    $view = array(
        'wastes' => array(),
        'events' => array(),
        'next' => null,
        'summary' => 'Keine Abholtermine verfügbar.',
        'updated_at' => '',
        'updated_ts' => 0,
        'address' => array('display' => ''),
        'stale' => false,
        'total_events' => 0,
    );
    if (!is_array($data) || !isset($data['waste_types']) || !is_array($data['waste_types'])) {
        return $view;
    }
    $view['updated_at'] = isset($data['updated_at']) ? (string) $data['updated_at'] : '';
    $view['updated_ts'] = isset($data['updated_ts']) ? (int) $data['updated_ts'] : 0;
    $view['address'] = isset($data['address']) && is_array($data['address']) ? $data['address'] : array('display' => '');
    $view['stale'] = $view['updated_ts'] > 0 && (time() - $view['updated_ts']) > 36 * 3600;

    $allEvents = array();
    foreach ($data['waste_types'] as $waste) {
        if (!is_array($waste)) {
            continue;
        }
        $name = isset($waste['name']) ? (string) $waste['name'] : '';
        $key = isset($waste['key']) ? (string) $waste['key'] : muell_key($name);
        $upcoming = array();
        $dates = isset($waste['dates']) && is_array($waste['dates']) ? $waste['dates'] : array();
        foreach ($dates as $date) {
            if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && $date >= $today) {
                $event = ui_event_fields($date, $today, $name);
                $event['waste'] = $name;
                $event['waste_key'] = $key;
                $upcoming[] = $event;
                $event['_order'] = count($allEvents);
                $allEvents[] = $event;
            }
        }
        $availableIntervals = array();
        if (isset($waste['available_intervals']) && is_array($waste['available_intervals'])) {
            foreach ($waste['available_intervals'] as $iv) {
                if (is_string($iv) && $iv !== '') {
                    $availableIntervals[] = $iv;
                }
            }
        }
        if (!count($availableIntervals) && isset($waste['interval']) && $waste['interval'] !== '') {
            $availableIntervals[] = (string) $waste['interval'];
        }
        $view['wastes'][] = array(
            'key' => $key,
            'name' => $name,
            'interval' => isset($waste['interval']) ? (string) $waste['interval'] : '',
            'available_intervals' => $availableIntervals,
            'next' => count($upcoming) ? $upcoming[0] : null,
            'upcoming' => $upcoming,
        );
        $view['total_events'] += count($upcoming);
    }

    usort($allEvents, function ($a, $b) {
        $cmp = strcmp($a['date'], $b['date']);
        if ($cmp !== 0) {
            return $cmp;
        }
        return $a['_order'] - $b['_order'];
    });
    foreach ($allEvents as $i => $event) {
        unset($allEvents[$i]['_order']);
    }
    $view['events'] = $allEvents;
    if (count($allEvents)) {
        $view['next'] = $allEvents[0];
        $view['summary'] = 'Nächste Abholung: ' . $allEvents[0]['display'];
    }
    return $view;
}

$config = load_json_file($configFile);
if (!is_array($config)) {
    $config = default_config();
}
$config = array_merge(default_config(), $config);
$formConfig = $config;
$flash = null;

// ---------------------------------------------------------------------------
// Formularaktionen
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = (string) $_POST['action'];

    if ($action === 'save_update' || $action === 'save_intervals' || $action === 'refresh') {
        $newConfig = null;
        $successTitle = $L['FLASH.UPDATED_TITLE'];
        $successText = $L['FLASH.UPDATED_TEXT'];
        $errorTitle = $L['FLASH.UPDATE_FAILED_TITLE'];

        if ($action === 'save_update') {
            $districts = mr_districts();
            $districtInput = isset($_POST['district']) ? trim(strip_tags((string) $_POST['district'])) : '';
            if (!array_key_exists($districtInput, $districts)) {
                $districtInput = '';
            }
            $attempt = array(
                'district' => $districtInput,
                'city' => isset($_POST['city']) ? trim(strip_tags((string) $_POST['city'])) : '',
                'street' => isset($_POST['street']) ? trim(strip_tags((string) $_POST['street'])) : '',
                'house_number' => isset($_POST['house_number']) ? trim(strip_tags((string) $_POST['house_number'])) : '',
            );
            $attempt['city'] = (string) preg_replace('/\s+/u', ' ', $attempt['city']);
            $attempt['street'] = (string) preg_replace('/\s+/u', ' ', $attempt['street']);
            $formConfig = array_merge($formConfig, $attempt);

            $errors = array();
            if ($attempt['district'] === '') {
                $errors[] = $L['FLASH.INPUT_DISTRICT'];
            }
            if ($attempt['city'] === '') {
                $errors[] = $L['FLASH.INPUT_CITY'];
            }
            if ($attempt['street'] === '') {
                $errors[] = $L['FLASH.INPUT_STREET'];
            }
            if ($attempt['house_number'] === '') {
                $errors[] = $L['FLASH.INPUT_HOUSE'];
            }
            if (strlen($attempt['city']) > 120 || strlen($attempt['street']) > 120 || strlen($attempt['house_number']) > 20) {
                $errors[] = $L['FLASH.INPUT_TOO_LONG'];
            }

            if (count($errors)) {
                $flash = array('type' => 'error', 'title' => $L['FLASH.INPUT_INCOMPLETE_TITLE'], 'text' => implode(' ', $errors));
            } else {
                $addressChanged = (
                    $attempt['district'] !== (string) $config['district']
                    || $attempt['city'] !== (string) $config['city']
                    || $attempt['street'] !== (string) $config['street']
                    || $attempt['house_number'] !== (string) $config['house_number']
                );
                // Bei neuer Adresse alte Rhythmus-Auswahl verwerfen; gleiche Adresse behält sie bei.
                if (!$addressChanged && isset($config['intervals']) && is_array($config['intervals']) && count($config['intervals'])) {
                    $attempt['intervals'] = $config['intervals'];
                }
                $newConfig = $attempt;
                $successTitle = $L['FLASH.SAVED_TITLE'];
                $successText = $L['FLASH.SAVED_TEXT'];
                $errorTitle = $L['FLASH.SAVE_FAILED_TITLE'];
            }
        } elseif ($action === 'save_intervals') {
            $intervals = array();
            if (isset($_POST['intervals']) && is_array($_POST['intervals'])) {
                foreach ($_POST['intervals'] as $key => $val) {
                    $key = (string) $key;
                    if (!preg_match('/^[a-z0-9_-]{1,60}$/', $key) || !is_scalar($val)) {
                        continue;
                    }
                    $val = trim(strip_tags((string) $val));
                    if ($val !== '' && strlen($val) <= 80) {
                        $intervals[$key] = $val;
                    }
                }
            }
            $newConfig = $config;
            if (count($intervals)) {
                $newConfig['intervals'] = $intervals;
            } else {
                unset($newConfig['intervals']);
            }
            $successTitle = $L['FLASH.INTERVALS_SAVED_TITLE'];
            $successText = $L['FLASH.INTERVALS_SAVED_TEXT'];
            $errorTitle = $L['FLASH.UPDATE_FAILED_TITLE'];
        }

        if ($newConfig !== null) {
            if (!save_json_file($configFile, $newConfig)) {
                $flash = array('type' => 'error', 'title' => $errorTitle, 'text' => $L['FLASH.SAVE_FAILED']);
            } else {
                $config = $newConfig;
                $formConfig = array_merge($formConfig, array(
                    'city' => $config['city'],
                    'street' => $config['street'],
                    'house_number' => $config['house_number'],
                ));
                list($rc, $cmdOutput) = run_updater($updateScript);
                $statusAfter = load_json_file($statusFile);
                $ok = ($rc === 0 && is_array($statusAfter) && !empty($statusAfter['success']));
                if ($ok) {
                    $flash = array('type' => 'success', 'title' => $successTitle, 'text' => $successText);
                } else {
                    $errText = (is_array($statusAfter) && !empty($statusAfter['error']))
                        ? $statusAfter['error']
                        : sprintf($L['FLASH.UPDATER_CODE'], $rc);
                    $flash = array('type' => 'error', 'title' => $errorTitle, 'text' => $errText);
                }
            }
        } elseif ($action === 'refresh') {
            list($rc, $cmdOutput) = run_updater($updateScript);
            $statusAfter = load_json_file($statusFile);
            $ok = ($rc === 0 && is_array($statusAfter) && !empty($statusAfter['success']));
            if ($ok) {
                $flash = array('type' => 'success', 'title' => $L['FLASH.UPDATED_TITLE'], 'text' => $L['FLASH.UPDATED_TEXT']);
            } else {
                $errText = (is_array($statusAfter) && !empty($statusAfter['error']))
                    ? $statusAfter['error']
                    : sprintf($L['FLASH.UPDATER_CODE'], $rc);
                $flash = array('type' => 'error', 'title' => $L['FLASH.UPDATE_FAILED_TITLE'], 'text' => $errText);
            }
        }
    }
}

$status = load_json_file($statusFile);
$data = load_json_file($dataFile);
$today = date('Y-m-d');
$view = build_view($data, $today);

// Fehlermeldung aus einem früheren Cron-Lauf anzeigen, wenn keine Daten vorhanden sind
// oder die letzte Aktualisierung fehlgeschlagen ist.
$lastError = (is_array($status) && isset($status['success']) && !$status['success'] && !empty($status['error']))
    ? (string) $status['error']
    : '';

$scheme = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
$host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== '' ? (string) $_SERVER['HTTP_HOST'] : 'LOXBERRY-IP';
$apiBase = $scheme . '://' . $host . '/plugins/' . rawurlencode($lbpplugindir) . '/api.php';
$webPageUrl = $scheme . '://' . $host . '/plugins/' . rawurlencode($lbpplugindir) . '/next.html';
$districts = mr_districts();

$logTail = '';
if (is_readable($logFile)) {
    $logContent = (string) @file_get_contents($logFile);
    $logLines = preg_split('/\r?\n/', trim($logContent));
    if (is_array($logLines)) {
        $logTail = implode("\n", array_slice($logLines, -12));
    }
}

LBWeb::lbheader($L['PAGE.TITLE'], 'help.html', 'help.html', true);
include $lbptemplatedir . '/index.php';
LBWeb::lbfooter();
