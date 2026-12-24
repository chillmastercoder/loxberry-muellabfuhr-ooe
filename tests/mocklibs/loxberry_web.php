<?php
// Test-Mock für LoxBerry-Webfunktionen (nur für lokale Tests, nicht Teil des Plugins).
class LBWeb
{
    public static function lbheader($pagetitle = '', $helpurl = '', $helptemplate = '', $nojqm = false)
    {
        echo "<!DOCTYPE html><html lang=\"de\"><head><meta charset=\"utf-8\"><title>" . htmlspecialchars($pagetitle, ENT_QUOTES, 'UTF-8') . "</title></head><body>\n";
        echo '<div class="mock-nav"><strong>' . htmlspecialchars($pagetitle, ENT_QUOTES, 'UTF-8') . '</strong></div>' . "\n";
    }

    public static function lbfooter()
    {
        echo "\n</body></html>\n";
    }
}
