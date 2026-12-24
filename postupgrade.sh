#!/bin/bash
# postupgrade.sh – stellt Konfiguration und Termine nach einem Plugin-Update wieder her.
# Läuft als Benutzer "loxberry" NACH postinstall.
#
# Argumente: $1 Temp-Ordner, $2 Plugin-Name, $3 Plugin-Ordner, $4 Version,
#            $5 unbenutzt, $6 voller Temp-Pfad

PTEMPPATH=$6
PDIR=$3
PCONFIG=$LBPCONFIG/$PDIR
PDATA=$LBPDATA/$PDIR
PBIN=$LBPBIN/$PDIR
BACKUP="$PTEMPPATH/.muellabfuhr_ooe_upgrade_backup"

if [ ! -d "$BACKUP" ]; then
    echo "<INFO> Keine Update-Sicherung vorhanden – nichts wiederherzustellen."
    exit 0
fi

echo "<INFO> Müllabfuhr Oberösterreich: stelle gesicherte Konfiguration und Termine wieder her"
mkdir -p "$PCONFIG" "$PDATA"

if [ -f "$BACKUP/config/config.json" ]; then
    cp -a "$BACKUP/config/config.json" "$PCONFIG/config.json"
    echo "<OK> Konfiguration wiederhergestellt."
fi

if [ -d "$BACKUP/data" ]; then
    cp -a "$BACKUP/data/." "$PDATA/" 2>/dev/null
    echo "<OK> Termine und Status wiederhergestellt."
fi

chmod 755 "$PBIN/update.py" 2>/dev/null

PYTHON=/usr/bin/python3
[ -x "$PYTHON" ] || PYTHON=python3

# Statische HTML aus den wiederhergestellten Daten neu erzeugen. Falls keine
# Termine gesichert waren, einmalig neu laden.
if [ ! -f "$PDATA/data.json" ] && [ -f "$PCONFIG/config.json" ] && [ -f "$PBIN/update.py" ]; then
    echo "<INFO> Keine gesicherten Termine vorhanden – lade Termine neu."
    "$PYTHON" "$PBIN/update.py" 2>&1 | sed 's/^/<INFO> /'
elif [ -f "$PBIN/update.py" ]; then
    "$PYTHON" "$PBIN/update.py" --render-only --quiet 2>&1 | sed 's/^/<INFO> /'
fi

rm -rf "$BACKUP"
exit 0
