#!/bin/bash
# preupgrade.sh – sichert Konfiguration und Termine vor einem Plugin-Update.
# Läuft als Benutzer "loxberry" VOR dem Löschen der alten Installation.
#
# Argumente: $1 Temp-Ordner, $2 Plugin-Name, $3 Plugin-Ordner, $4 Version,
#            $5 unbenutzt, $6 voller Temp-Pfad

PTEMPPATH=$6
PDIR=$3
PCONFIG=$LBPCONFIG/$PDIR
PDATA=$LBPDATA/$PDIR
BACKUP="$PTEMPPATH/.muellabfuhr_ooe_upgrade_backup"

echo "<INFO> Müllabfuhr Oberösterreich: sichere Konfiguration und Termine für das Update"
rm -rf "$BACKUP"
mkdir -p "$BACKUP/config" "$BACKUP/data"

if [ -f "$PCONFIG/config.json" ]; then
    cp -a "$PCONFIG/config.json" "$BACKUP/config/config.json"
    echo "<OK> Konfiguration gesichert."
else
    echo "<INFO> Keine bestehende Konfiguration gefunden."
fi

if [ -d "$PDATA" ]; then
    cp -a "$PDATA/." "$BACKUP/data/" 2>/dev/null
    rm -f "$BACKUP/data/update.lock" 2>/dev/null
    echo "<OK> Termine und Status gesichert."
fi

exit 0
