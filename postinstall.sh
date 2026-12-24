#!/bin/bash
# postinstall.sh – läuft als Benutzer "loxberry" nach dem Kopieren der Dateien.
#
# Argumente: $1 Temp-Ordner, $2 Plugin-Name, $3 Plugin-Ordner, $4 Version,
#            $5 unbenutzt, $6 voller Temp-Pfad

COMMAND=$0
PSHNAME=$2
PDIR=$3
PVERSION=$4
PTEMPPATH=$6

PBIN=$LBPBIN/$PDIR
PHTMLAUTH=$LBPHTMLAUTH/$PDIR
PDATA=$LBPDATA/$PDIR
PLOG=$LBPLOG/$PDIR
PCONFIG=$LBPCONFIG/$PDIR

echo "<INFO> Müllabfuhr Oberösterreich: Installation in $PDIR (Version $PVERSION)"
echo "<INFO> Plugin-Bin: $PBIN"
echo "<INFO> Plugin-Config: $PCONFIG"
echo "<INFO> Plugin-Data: $PDATA"

chmod 755 "$PBIN/update.py" 2>/dev/null
mkdir -p "$PDATA" "$PLOG" 2>/dev/null

PYTHON=/usr/bin/python3
[ -x "$PYTHON" ] || PYTHON=python3

# Bei einem Update wurden Konfiguration und Termine in preupgrade.sh gesichert
# und werden in postupgrade.sh wiederhergestellt. Dann keine Erstabfrage auslösen.
if [ -d "$PTEMPPATH/.muellabfuhr_ooe_upgrade_backup" ]; then
    echo "<INFO> Update erkannt: überspringe Erstabfrage, stelle Daten in postupgrade.sh wieder her."
    exit 0
fi

if [ -f "$PBIN/update.py" ]; then
    echo "<INFO> Prüfe konfigurierte Adresse und lade ggf. Abfuhrtermine ..."
    "$PYTHON" "$PBIN/update.py" 2>&1 | sed 's/^/<INFO> /'
    RC=${PIPESTATUS[0]}
    if [ "$RC" -eq 0 ]; then
        echo "<OK> Abfuhrtermine und statische HTML wurden geladen."
    elif [ "$RC" -eq 3 ]; then
        echo "<OK> Keine Adresse voreingestellt. Bitte im Plugin Bezirk, Ort, Straße und Hausnummer eingeben."
    else
        echo "<WARNING> Erste Abfrage fehlgeschlagen (Code $RC). Bitte im Plugin die Adresse prüfen und erneut speichern."
    fi
else
    echo "<WARNING> update.py wurde nicht gefunden: $PBIN/update.py"
fi

exit 0
