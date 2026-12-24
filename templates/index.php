<?php
/**
 * Template für das Müllabfuhr-Oberösterreich-Plugin.
 * Variablen kommen aus webfrontend/htmlauth/index.php.
 */
if (!isset($L) || !isset($view)) {
    exit;
}

$colorFor = function ($key) {
    $map = array(
        'restabfall' => '#475569',
        'bioabfall' => '#2f8f4e',
        'gelber-sack' => '#c99700',
        'altpapier' => '#2563a6',
        'glas' => '#0f8b8d',
        'sperrmuell' => '#8b5e3c',
    );
    return isset($map[$key]) ? $map[$key] : '#277e41';
};

$monthShort = array(
    1 => 'JAN', 2 => 'FEB', 3 => 'MÄR', 4 => 'APR', 5 => 'MAI', 6 => 'JUN',
    7 => 'JUL', 8 => 'AUG', 9 => 'SEP', 10 => 'OKT', 11 => 'NOV', 12 => 'DEZ',
);

$relText = function ($days) use ($L) {
    if ($days === 0) {
        return $L['NEXT.TODAY'];
    }
    if ($days === 1) {
        return $L['NEXT.TOMORROW'];
    }
    if ($days > 1) {
        return sprintf($L['NEXT.IN_DAYS'], $days);
    }
    return '';
};

$fmtUpdated = '';
if (!empty($view['updated_at'])) {
    try {
        $dt = new DateTimeImmutable($view['updated_at']);
        $fmtUpdated = $dt->format('d.m.Y H:i');
    } catch (Exception $e) {
        $fmtUpdated = (string) $view['updated_at'];
    }
}

$hasData = count($view['wastes']) > 0;
$events = $view['events'];
$displayEvents = array_slice($events, 0, 8);
$intervalWastes = array();
foreach ($view['wastes'] as $candidateWaste) {
    if (count($candidateWaste['available_intervals']) > 1) {
        $intervalWastes[] = $candidateWaste;
    }
}

$apiRows = array();
if ($view['next'] !== null) {
    $next = $view['next'];
    $apiRows[] = array($L['LOXONE.ROW_ALL_DAYS'], $apiBase . '?waste=all&value=days', (string) $next['days']);
    $apiRows[] = array($L['LOXONE.ROW_ALL_DATE'], $apiBase . '?waste=all&value=date_de', $next['date_de']);
    $apiRows[] = array($L['LOXONE.ROW_ALL_DISPLAY'], $apiBase . '?waste=all&value=display', $next['display']);
}
foreach ($view['wastes'] as $waste) {
    if ($waste['next'] === null) {
        continue;
    }
    $w = $waste['next'];
    $apiRows[] = array(
        sprintf($L['LOXONE.ROW_DAYS'], $waste['name']),
        $apiBase . '?waste=' . rawurlencode($waste['key']) . '&value=days',
        (string) $w['days'],
    );
    $apiRows[] = array(
        sprintf($L['LOXONE.ROW_DATE'], $waste['name']),
        $apiBase . '?waste=' . rawurlencode($waste['key']) . '&value=date_de',
        $w['date_de'],
    );
    $apiRows[] = array(
        sprintf($L['LOXONE.ROW_DISPLAY'], $waste['name']),
        $apiBase . '?waste=' . rawurlencode($waste['key']) . '&value=display',
        $w['display'],
    );
}
?>
<style>
.mr-wrap {
    --mr-green: #277e41;
    --mr-green-dark: #1c5e30;
    --mr-text: #1d2b24;
    --mr-muted: #5f6f66;
    --mr-border: #dbe5df;
    --mr-bg: #f4f7f5;
    --mr-card: #ffffff;
    max-width: 1120px;
    margin: 0 auto;
    padding: 4px 4px 32px;
    color: var(--mr-text);
    font-size: 15px;
    line-height: 1.45;
    box-sizing: border-box;
}
.mr-wrap *, .mr-wrap *::before, .mr-wrap *::after { box-sizing: border-box; }
.mr-wrap h2, .mr-wrap h3, .mr-wrap h4 { margin: 0; color: var(--mr-text); font-weight: 700; line-height: 1.2; }
.mr-wrap p { margin: 0; }
.mr-wrap code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.86em; }

.mr-hero {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    padding: 24px 26px;
    border-radius: 18px;
    color: #fff;
    background: linear-gradient(130deg, #1f6f3a 0%, #2f8f4e 58%, #56a86a 100%);
    box-shadow: 0 10px 26px rgba(31, 111, 58, 0.2);
    margin-bottom: 18px;
}
.mr-kicker { font-size: 12px; letter-spacing: 0.08em; text-transform: uppercase; opacity: 0.85; font-weight: 700; margin-bottom: 7px; }
.mr-hero h2 { color: #fff; font-size: 27px; margin-bottom: 7px; }
.mr-hero p { color: rgba(255,255,255,0.9); max-width: 650px; }
.mr-hero-meta { text-align: right; min-width: 190px; }
.mr-meta-line { font-size: 13px; margin-top: 9px; opacity: 0.95; }
.mr-meta-line strong { display: block; font-size: 15px; }
.mr-pill {
    display: inline-flex; align-items: center; gap: 7px;
    border-radius: 999px; padding: 5px 12px;
    font-size: 12px; font-weight: 700; letter-spacing: 0.02em;
    background: rgba(255,255,255,0.18); color: #fff; border: 1px solid rgba(255,255,255,0.25);
}
.mr-pill::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
.mr-pill-ok { background: #e7f6eb; color: #1f6f3a; border-color: #bfe4c8; }
.mr-pill-warn { background: #fff5d9; color: #7a5a00; border-color: #f0d98b; }
.mr-pill-err { background: #fdeaea; color: #9d2424; border-color: #f3bcbc; }

.mr-alert {
    display: flex; flex-wrap: wrap; gap: 6px 12px; align-items: baseline;
    padding: 12px 16px; border-radius: 12px; margin-bottom: 12px;
    border: 1px solid transparent; background: #eef4f0;
}
.mr-alert strong { font-weight: 700; }
.mr-alert-success { background: #e8f6ec; border-color: #bfe3c8; color: #1d5c2f; }
.mr-alert-error { background: #fdeeee; border-color: #f2c0c0; color: #8e2222; }
.mr-alert-warning { background: #fff7df; border-color: #f0dca0; color: #6f5200; }
.mr-alert-info { background: #edf4fb; border-color: #c5dcf1; color: #1f4f7a; }

.mr-grid { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(300px, 1fr); gap: 18px; align-items: start; margin-bottom: 18px; }
.mr-card {
    background: var(--mr-card);
    border: 1px solid var(--mr-border);
    border-radius: 16px;
    padding: 20px 22px;
    box-shadow: 0 4px 16px rgba(29, 43, 36, 0.045);
    margin-bottom: 18px;
}
.mr-grid .mr-card { margin-bottom: 0; }
.mr-card-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
.mr-card-head h3 { font-size: 19px; }
.mr-chip {
    display: inline-flex; align-items: center; white-space: nowrap;
    padding: 4px 10px; border-radius: 999px;
    font-size: 12px; font-weight: 700; color: #315b3e; background: #edf5ef; border: 1px solid #d5e6da;
}
.mr-muted { color: var(--mr-muted); }
.mr-small { font-size: 12.5px; }
.mr-section { margin-top: 4px; margin-bottom: 18px; }
.mr-section > h3 { font-size: 20px; margin: 6px 2px 12px; }

.mr-timeline { display: flex; flex-direction: column; gap: 9px; }
.mr-event {
    display: flex; align-items: center; gap: 14px;
    padding: 10px 12px; border-radius: 13px;
    border: 1px solid #e7eee9; background: #fbfcfb;
}
.mr-event.is-next { border-color: #a9d6b6; background: #f1f9f3; box-shadow: inset 3px 0 0 var(--mr-green); }
.mr-date-box {
    flex: 0 0 58px; width: 58px; border-radius: 11px; overflow: hidden; text-align: center;
    background: #fff; border: 1px solid #e0e8e3;
}
.mr-date-month { display: block; padding: 3px 0; background: var(--wc, var(--mr-green)); color: #fff; font-size: 10px; font-weight: 800; letter-spacing: 0.06em; }
.mr-date-day { display: block; padding: 3px 0 4px; font-size: 22px; line-height: 1.15; font-weight: 800; color: var(--mr-text); }
.mr-event-body { min-width: 0; flex: 1; }
.mr-event-top { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; }
.mr-event-top strong { font-size: 15.5px; }
.mr-event-sub { color: var(--mr-muted); font-size: 13px; margin-top: 2px; }
.mr-rel { font-weight: 700; color: var(--mr-green-dark); }
.mr-event.is-today .mr-rel, .mr-next-badge.is-today { color: #a34a00; }

.mr-field { margin-bottom: 11px; }
.mr-field label { display: block; font-size: 12.5px; font-weight: 700; color: #3e5146; margin-bottom: 4px; }
.mr-input {
    width: 100%; padding: 9px 11px; border-radius: 9px;
    border: 1px solid #cbd8d0; background: #fff; color: var(--mr-text);
    font-size: 15px; line-height: 1.3; outline: none;
}
.mr-input:focus { border-color: var(--mr-green); box-shadow: 0 0 0 3px rgba(39,126,65,0.14); }
.mr-input[disabled] { background: #f2f5f3; color: #5b6b62; }
.mr-actions { display: flex; flex-wrap: wrap; gap: 9px; margin-top: 4px; }
.mr-btn {
    display: inline-flex; align-items: center; justify-content: center;
    padding: 9px 14px; border-radius: 9px; border: 1px solid transparent;
    font-size: 14px; font-weight: 700; cursor: pointer; text-decoration: none;
    transition: background 0.15s ease, transform 0.05s ease;
}
.mr-btn:active { transform: translateY(1px); }
.mr-btn[disabled] { opacity: 0.65; cursor: wait; }
.mr-btn-primary { background: var(--mr-green); color: #fff; }
.mr-btn-primary:hover { background: var(--mr-green-dark); color: #fff; }
.mr-btn-ghost { background: #fff; color: var(--mr-green-dark); border-color: #bcd5c4; }
.mr-btn-ghost:hover { background: #f1f8f3; color: var(--mr-green-dark); }
.mr-hint { margin-top: 12px; padding: 9px 11px; border-radius: 9px; background: #f6f9f7; color: #53645a; font-size: 12.5px; }
.mr-saved { margin-top: 12px; padding-top: 12px; border-top: 1px dashed var(--mr-border); font-size: 13px; color: var(--mr-muted); }
.mr-saved strong { display: block; color: var(--mr-text); font-size: 14.5px; margin-top: 2px; }
.mr-link { color: var(--mr-green-dark); font-weight: 700; text-decoration: none; }
.mr-link:hover { text-decoration: underline; }

.mr-interval-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px 16px; margin-bottom: 12px; }
.mr-interval-card { border-left: 4px solid var(--mr-green); }
.mr-waste-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; align-items: start; }
.mr-waste-card { margin-bottom: 0; padding: 17px 17px 15px; border-top: 4px solid var(--wc, var(--mr-green)); }
.mr-waste-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 12px; }
.mr-waste-head .mr-chip { white-space: normal; text-align: right; line-height: 1.25; }
.mr-waste-title { display: flex; align-items: center; gap: 8px; min-width: 0; }
.mr-waste-dot { width: 10px; height: 10px; border-radius: 50%; background: var(--wc, var(--mr-green)); flex: 0 0 10px; }
.mr-waste-title h4 { font-size: 17px; overflow-wrap: anywhere; }
.mr-next-label { font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.06em; color: var(--mr-muted); font-weight: 700; }
.mr-next-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 10px; margin: 2px 0 2px; }
.mr-big-date { font-size: 25px; font-weight: 800; letter-spacing: -0.01em; color: var(--mr-text); line-height: 1.15; }
.mr-next-badge { display: inline-flex; align-items: center; padding: 3px 9px; border-radius: 999px; background: #e8f5ec; color: var(--mr-green-dark); font-size: 12.5px; font-weight: 800; }
.mr-weekday { color: var(--mr-muted); font-size: 13px; margin-bottom: 12px; }
.mr-chips { display: flex; flex-wrap: wrap; gap: 6px; }
.mr-chip-date {
    display: inline-flex; align-items: center; padding: 3px 8px; border-radius: 7px;
    background: #f4f7f5; border: 1px solid #e1e9e4; color: #3d5045;
    font-size: 12px; font-weight: 600; white-space: nowrap;
}
.mr-details { margin-top: 11px; }
.mr-details summary { cursor: pointer; color: var(--mr-green-dark); font-weight: 700; font-size: 13px; outline: none; }
.mr-details summary:hover { text-decoration: underline; }
.mr-details[open] summary { margin-bottom: 9px; }

.mr-url-box { display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: baseline; padding: 10px 12px; border-radius: 10px; background: #f4f7f5; border: 1px solid #e0e9e3; margin: 12px 0 14px; }
.mr-url-box span { font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; color: var(--mr-muted); }
.mr-url-box code { overflow-wrap: anywhere; }
.mr-url-box .mr-link { font-size: 12.5px; }
.mr-table-wrap { overflow-x: auto; border: 1px solid var(--mr-border); border-radius: 11px; }
.mr-table { width: 100%; border-collapse: collapse; font-size: 13px; min-width: 700px; }
.mr-table th { text-align: left; padding: 9px 11px; background: #f4f7f5; color: #42554a; font-size: 12px; text-transform: uppercase; letter-spacing: 0.04em; border-bottom: 1px solid var(--mr-border); }
.mr-table td { padding: 9px 11px; border-bottom: 1px solid #e9efeb; vertical-align: top; }
.mr-table tr:last-child td { border-bottom: 0; }
.mr-table td:first-child { font-weight: 700; white-space: nowrap; }
.mr-table td:nth-child(2) { width: 55%; }
.mr-table td:nth-child(3) { font-weight: 700; color: var(--mr-green-dark); }
.mr-table .mr-url { color: #33483b; overflow-wrap: anywhere; word-break: break-all; font-size: 12px; }
.mr-loxone .mr-details { margin-top: 13px; color: var(--mr-muted); font-size: 13px; }

.mr-log { margin-bottom: 10px; }
.mr-log summary { cursor: pointer; font-weight: 700; }
.mr-log pre { margin: 10px 0 0; padding: 12px; border-radius: 9px; background: #1f2b24; color: #dce9e1; overflow-x: auto; font-size: 12px; line-height: 1.5; white-space: pre-wrap; overflow-wrap: anywhere; }
.mr-footer { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; color: var(--mr-muted); font-size: 12.5px; padding: 2px 4px; }

@media (max-width: 960px) {
    .mr-grid { grid-template-columns: 1fr; }
    .mr-waste-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 640px) {
    .mr-hero { padding: 20px 18px; border-radius: 14px; }
    .mr-hero h2 { font-size: 23px; }
    .mr-hero-meta { text-align: left; }
    .mr-card { padding: 17px 15px; border-radius: 13px; }
    .mr-waste-grid { grid-template-columns: 1fr; }
    .mr-event { padding: 9px; gap: 10px; }
    .mr-date-box { flex-basis: 52px; width: 52px; }
    .mr-date-day { font-size: 20px; }
    .mr-table td:first-child { white-space: normal; }
}
</style>

<div class="mr-wrap">

    <div class="mr-hero">
        <div>
            <div class="mr-kicker"><?= h($L['PAGE.KICKER']) ?></div>
            <h2><?= h($L['PAGE.HEADLINE']) ?></h2>
            <p><?= h($L['PAGE.SUBTITLE']) ?></p>
        </div>
        <div class="mr-hero-meta">
            <?php if ($hasData && !$view['stale']): ?>
                <span class="mr-pill mr-pill-ok"><?= h($L['STATUS.ACTIVE']) ?></span>
            <?php elseif ($hasData && $view['stale']): ?>
                <span class="mr-pill mr-pill-warn"><?= h($L['STATUS.STALE_PILL']) ?></span>
            <?php elseif ($lastError !== ''): ?>
                <span class="mr-pill mr-pill-err"><?= h($L['STATUS.ERROR_PILL']) ?></span>
            <?php else: ?>
                <span class="mr-pill"><?= h($L['STATUS.NEVER']) ?></span>
            <?php endif; ?>
            <div class="mr-meta-line">
                <span><?= h($L['STATUS.UPDATED']) ?>:</span>
                <strong><?= h($fmtUpdated !== '' ? $fmtUpdated : $L['STATUS.NEVER']) ?></strong>
            </div>
        </div>
    </div>

    <?php if (is_array($flash)): ?>
        <div class="mr-alert mr-alert-<?= h($flash['type']) ?>">
            <strong><?= h($flash['title']) ?></strong>
            <span><?= h($flash['text']) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($lastError !== '' && (!is_array($flash) || $flash['type'] !== 'error')): ?>
        <div class="mr-alert mr-alert-error">
            <strong><?= h($L['STATUS.ERROR_TITLE']) ?>:</strong>
            <span><?= h($lastError) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($hasData && $view['stale']): ?>
        <div class="mr-alert mr-alert-warning">
            <strong><?= h($L['STATUS.STALE_PILL']) ?>:</strong>
            <span><?= h($L['STATUS.STALE_TEXT']) ?></span>
        </div>
    <?php endif; ?>

    <div class="mr-grid">
        <section class="mr-card">
            <div class="mr-card-head">
                <h3><?= h($L['NEXT.HEADING']) ?></h3>
                <?php if ($hasData): ?>
                    <span class="mr-chip"><?= h(sprintf($L['NEXT.COUNT'], $view['total_events'])) ?></span>
                <?php endif; ?>
            </div>

            <?php if ($view['next'] !== null): ?>
                <div class="mr-timeline">
                    <?php foreach ($displayEvents as $i => $event): ?>
                        <?php
                        $color = $colorFor($event['waste_key']);
                        $day = substr($event['date'], 8, 2);
                        $month = (int) substr($event['date'], 5, 2);
                        $rel = $relText((int) $event['days']);
                        ?>
                        <div class="mr-event<?= $i === 0 ? ' is-next' : '' ?><?= ((int) $event['days'] === 0) ? ' is-today' : '' ?>">
                            <div class="mr-date-box" style="--wc: <?= h($color) ?>;">
                                <span class="mr-date-month"><?= h($monthShort[$month] ?? '') ?></span>
                                <span class="mr-date-day"><?= h($day) ?></span>
                            </div>
                            <div class="mr-event-body">
                                <div class="mr-event-top">
                                    <strong><?= h($event['waste']) ?></strong>
                                    <?php if ($i === 0): ?>
                                        <span class="mr-chip"><?= h($L['WASTE.NEXT_LABEL']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="mr-event-sub">
                                    <?= h($event['weekday']) ?>, <?= h($event['date_de']) ?>
                                    <?php if ($rel !== ''): ?>
                                        · <span class="mr-rel"><?= h($rel) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (count($events) > count($displayEvents)): ?>
                    <p class="mr-small mr-muted" style="margin-top:11px;"><?= h(sprintf($L['NEXT.COUNT'], count($events))) ?></p>
                <?php endif; ?>
            <?php else: ?>
                <p class="mr-muted"><?= h($L['NEXT.EMPTY']) ?></p>
            <?php endif; ?>
        </section>

        <section class="mr-card" id="adresse">
            <div class="mr-card-head">
                <h3><?= h($L['ADDRESS.HEADING']) ?></h3>
                <span class="mr-chip"><?= h($formConfig['district'] !== '' ? $formConfig['district'] : 'Oberösterreich') ?></span>
            </div>
            <p class="mr-muted mr-small" style="margin-bottom:14px;"><?= h($L['ADDRESS.INTRO']) ?></p>

            <form method="post" action="index.php" id="mr-address-form" autocomplete="off">
                <input type="hidden" name="action" value="save_update">
                <div class="mr-field">
                    <label for="mr-district"><?= h($L['ADDRESS.DISTRICT']) ?></label>
                    <select class="mr-input" data-role="none" id="mr-district" name="district" required>
                        <option value=""><?= h($L['ADDRESS.DISTRICT_PLACEHOLDER']) ?></option>
                        <?php foreach ($districts as $districtValue => $districtLabel): ?>
                            <option value="<?= h($districtValue) ?>"<?= ($formConfig['district'] === $districtValue) ? ' selected' : '' ?>><?= h($districtLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mr-field">
                    <label for="mr-city"><?= h($L['ADDRESS.CITY']) ?></label>
                    <input class="mr-input" data-role="none" type="text" id="mr-city" name="city" maxlength="120" required
                           value="<?= h($formConfig['city']) ?>" placeholder="<?= h($L['ADDRESS.PH_CITY']) ?>">
                </div>
                <div class="mr-field">
                    <label for="mr-street"><?= h($L['ADDRESS.STREET']) ?></label>
                    <input class="mr-input" data-role="none" type="text" id="mr-street" name="street" maxlength="120" required
                           value="<?= h($formConfig['street']) ?>" placeholder="<?= h($L['ADDRESS.PH_STREET']) ?>">
                </div>
                <div class="mr-field">
                    <label for="mr-house"><?= h($L['ADDRESS.HOUSE_NUMBER']) ?></label>
                    <input class="mr-input" data-role="none" type="text" id="mr-house" name="house_number" maxlength="20" required
                           value="<?= h($formConfig['house_number']) ?>" placeholder="<?= h($L['ADDRESS.PH_HOUSE']) ?>">
                </div>
                <div class="mr-actions">
                    <button type="submit" class="mr-btn mr-btn-primary" data-role="none" id="mr-save-btn"
                            data-loading="<?= h($L['ADDRESS.BTN_LOADING']) ?>">
                        <?= h($L['ADDRESS.BTN_SAVE']) ?>
                    </button>
                </div>
            </form>

            <form method="post" action="index.php" id="mr-refresh-form" style="margin-top:9px;">
                <input type="hidden" name="action" value="refresh">
                <button type="submit" class="mr-btn mr-btn-ghost" data-role="none" id="mr-refresh-btn"
                        data-loading="<?= h($L['ADDRESS.BTN_LOADING']) ?>">
                    <?= h($L['ADDRESS.BTN_REFRESH']) ?>
                </button>
            </form>

            <p class="mr-hint"><?= h($L['ADDRESS.HINT_ADDRESS']) ?></p>
            <p class="mr-hint" style="margin-top:7px;"><?= h($L['ADDRESS.DISTRICT_HINT']) ?></p>

            <?php if (!empty($view['address']['display'])): ?>
                <div class="mr-saved">
                    <?= h($L['STATUS.SAVED_ADDRESS']) ?>
                    <strong><?= h($view['address']['display']) ?></strong>
                </div>
            <?php endif; ?>

            <p class="mr-small mr-muted" style="margin-top:13px;">
                <a class="mr-link" href="https://www.ooe-umweltverbaende.at/allgemein/module/wann_wird_mein_abfall_abgeholt.html"
                   target="_blank" rel="noopener noreferrer"><?= h($L['ADDRESS.SOURCE_LINK']) ?> ↗</a>
            </p>
            <p class="mr-small mr-muted" style="margin-top:7px;"><?= h($L['STATUS.NEXT_UPDATE_NOTE']) ?></p>
        </section>
    </div>

    <?php if ($hasData && count($intervalWastes)): ?>
        <section class="mr-card mr-interval-card" id="rhythmus">
            <div class="mr-card-head">
                <h3><?= h($L['INTERVAL.HEADING']) ?></h3>
                <span class="mr-chip"><?= h($L['INTERVAL.CURRENT']) ?>: <?= h(implode(', ', array_map(function ($w) { return $w['name'] . ' ' . $w['interval']; }, $intervalWastes))) ?></span>
            </div>
            <p class="mr-muted" style="margin-bottom:13px;"><?= h($L['INTERVAL.INTRO']) ?></p>
            <form method="post" action="index.php" id="mr-interval-form">
                <input type="hidden" name="action" value="save_intervals">
                <div class="mr-interval-grid">
                    <?php foreach ($intervalWastes as $waste): ?>
                        <div class="mr-field" style="margin-bottom:0;">
                            <label for="mr-interval-<?= h($waste['key']) ?>"><?= h($waste['name']) ?></label>
                            <select class="mr-input" data-role="none" id="mr-interval-<?= h($waste['key']) ?>" name="intervals[<?= h($waste['key']) ?>]">
                                <?php foreach ($waste['available_intervals'] as $option): ?>
                                    <option value="<?= h($option) ?>"<?= ($option === $waste['interval']) ? ' selected' : '' ?>><?= h($option) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="mr-btn mr-btn-primary" data-role="none" id="mr-interval-btn"
                        data-loading="<?= h($L['ADDRESS.BTN_LOADING']) ?>">
                    <?= h($L['INTERVAL.BTN_SAVE']) ?>
                </button>
            </form>
        </section>
    <?php endif; ?>

    <?php if ($hasData): ?>
        <section class="mr-section">
            <h3><?= h($L['WASTE.HEADING']) ?></h3>
            <div class="mr-waste-grid">
                <?php foreach ($view['wastes'] as $waste): ?>
                    <?php
                    $color = $colorFor($waste['key']);
                    $upcoming = $waste['upcoming'];
                    $next = $waste['next'];
                    ?>
                    <article class="mr-card mr-waste-card" style="--wc: <?= h($color) ?>;">
                        <div class="mr-waste-head">
                            <div class="mr-waste-title">
                                <span class="mr-waste-dot"></span>
                                <h4><?= h($waste['name']) ?></h4>
                            </div>
                            <?php if ($waste['interval'] !== ''): ?>
                                <span class="mr-chip"><?= h($waste['interval']) ?></span>
                            <?php endif; ?>
                        </div>

                        <?php if ($next !== null): ?>
                            <div class="mr-next-label"><?= h($L['WASTE.NEXT_LABEL']) ?></div>
                            <div class="mr-next-row">
                                <span class="mr-big-date"><?= h($next['date_de']) ?></span>
                                <span class="mr-next-badge<?= ((int) $next['days'] === 0) ? ' is-today' : '' ?>">
                                    <?= h($relText((int) $next['days'])) ?>
                                </span>
                            </div>
                            <div class="mr-weekday"><?= h($next['weekday']) ?></div>

                            <div class="mr-chips">
                                <?php foreach (array_slice($upcoming, 0, 6) as $item): ?>
                                    <span class="mr-chip-date" title="<?= h($item['weekday']) ?>"><?= h($item['date_de']) ?></span>
                                <?php endforeach; ?>
                            </div>

                            <?php if (count($upcoming) > 6): ?>
                                <details class="mr-details">
                                    <summary><?= h(sprintf($L['WASTE.ALL_DATES'], count($upcoming))) ?></summary>
                                    <div class="mr-chips">
                                        <?php foreach ($upcoming as $item): ?>
                                            <span class="mr-chip-date" title="<?= h($item['weekday']) ?>"><?= h($item['date_de']) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </details>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="mr-muted mr-small"><?= h($L['WASTE.NO_UPCOMING']) ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="mr-card mr-loxone" id="loxone">
        <div class="mr-card-head">
            <h3><?= h($L['LOXONE.HEADING']) ?></h3>
            <span class="mr-chip">WebPage · HTTP</span>
        </div>
        <p class="mr-muted"><?= h($L['LOXONE.WEBPAGE_TEXT']) ?></p>

        <div class="mr-url-box">
            <span><?= h($L['LOXONE.WEBPAGE_LABEL']) ?></span>
            <code><?= h($webPageUrl) ?></code>
            <a class="mr-link" href="<?= h($webPageUrl) ?>" target="_blank" rel="noopener noreferrer"><?= h($L['LOXONE.WEBPAGE_OPEN']) ?> ↗</a>
        </div>

        <p class="mr-muted" style="margin-top:16px;"><?= h($L['LOXONE.INTRO']) ?></p>

        <div class="mr-url-box">
            <span><?= h($L['LOXONE.BASE_URL']) ?></span>
            <code><?= h($apiBase) ?></code>
        </div>

        <?php if (count($apiRows)): ?>
            <div class="mr-table-wrap">
                <table class="mr-table">
                    <thead>
                        <tr>
                            <th><?= h($L['LOXONE.COL_INPUT']) ?></th>
                            <th><?= h($L['LOXONE.COL_URL']) ?></th>
                            <th><?= h($L['LOXONE.COL_VALUE']) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($apiRows as $row): ?>
                            <tr>
                                <td><?= h($row[0]) ?></td>
                                <td><code class="mr-url"><?= h($row[1]) ?></code></td>
                                <td><?= h($row[2]) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <details class="mr-details">
            <summary><?= h($L['LOXONE.MORE']) ?></summary>
            <p><?= h($L['LOXONE.MORE_TEXT']) ?></p>
            <p style="margin-top:8px;"><?= h($L['LOXONE.JSON_URL']) ?>:
                <a class="mr-link" href="<?= h($apiBase) ?>" target="_blank" rel="noopener noreferrer"><?= h($apiBase) ?></a>
            </p>
            <p style="margin-top:8px;"><?= h($L['LOXONE.NO_TERM_HINT']) ?> <?= h($L['LOXONE.DISPLAY_NOTE']) ?></p>
        </details>
    </section>

    <details class="mr-card mr-log">
        <summary><?= h($L['LOG.HEADING']) ?></summary>
        <pre><?= h($logTail !== '' ? $logTail : $L['LOG.EMPTY']) ?></pre>
    </details>

    <div class="mr-footer">
        <span><?= h($L['LOG.FOOTER']) ?> · v<?= h($version) ?></span>
        <span><?= h($L['STATUS.NEXT_UPDATE_NOTE']) ?></span>
    </div>
</div>

<script>
(function () {
    function bindLoading(formId, buttonId) {
        var form = document.getElementById(formId);
        var button = document.getElementById(buttonId);
        if (!form || !button) { return; }
        form.addEventListener('submit', function () {
            var label = button.getAttribute('data-loading') || button.textContent;
            button.disabled = true;
            button.textContent = label;
            // Buttons in anderen Formularen ebenfalls sperren, damit kein Doppel-Request entsteht.
            var other = document.getElementById(formId === 'mr-address-form' ? 'mr-refresh-btn' : 'mr-save-btn');
            if (other) { other.disabled = true; }
        });
    }
    bindLoading('mr-address-form', 'mr-save-btn');
    bindLoading('mr-refresh-form', 'mr-refresh-btn');
    bindLoading('mr-interval-form', 'mr-interval-btn');
})();
</script>
