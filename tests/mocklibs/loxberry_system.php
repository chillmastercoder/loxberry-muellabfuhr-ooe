<?php
// Test-Mock für LoxBerry-Systemfunktionen (nur für lokale Tests, nicht Teil des Plugins).
$sim = getenv('LBHOME_SIM');
if (!$sim) {
    $sim = '/app/tests/tmp/loxberry-sim';
}
$lbhomedir = $sim;
$lbpplugindir = 'muellabfuhr_ooe';
$lbpconfigdir = $sim . '/config/plugins/' . $lbpplugindir;
$lbpdatadir = $sim . '/data/plugins/' . $lbpplugindir;
$lbplogdir = $sim . '/log/plugins/' . $lbpplugindir;
$lbpbindir = $sim . '/bin/plugins/' . $lbpplugindir;
$lbptemplatedir = $sim . '/templates/plugins/' . $lbpplugindir;
$lbphtmlauthdir = $sim . '/webfrontend/htmlauth/plugins/' . $lbpplugindir;
$lbphtmldir = $sim . '/webfrontend/html/plugins/' . $lbpplugindir;

class LBSystem
{
    public static function pluginversion($queryname = '')
    {
        return '1.0.0';
    }

    public static function readlanguage($template = null, $genericlangfile = 'language.ini', $syslang = false)
    {
        global $lbptemplatedir;
        $lang = 'de';
        if (isset($_GET['lang'])) {
            $lang = substr($_GET['lang'], 0, 2);
        }
        $result = array();
        $files = array(
            $lbptemplatedir . '/lang/' . preg_replace('/\.ini$/', '_en.ini', $genericlangfile),
            $lbptemplatedir . '/lang/' . preg_replace('/\.ini$/', '_' . $lang . '.ini', $genericlangfile),
        );
        foreach ($files as $file) {
            if (!is_readable($file)) {
                continue;
            }
            $section = 'default';
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || $line[0] === ';') {
                    continue;
                }
                if ($line[0] === '[') {
                    $section = substr($line, 1, strpos($line, ']') - 1);
                    continue;
                }
                list($key, $value) = explode('=', $line, 2);
                $value = trim($value);
                if (strlen($value) > 1 && $value[0] === '"' && substr($value, -1) === '"') {
                    $value = substr($value, 1, -1);
                }
                $result[$section . '.' . trim($key)] = $value;
            }
        }
        return $result;
    }
}
