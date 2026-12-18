<?php

declare(strict_types=1);

/* Swiss German's chrome: only the words whose spelling differs from `de.php`,
   which is read for every other, so this file is the ß words written ss. */
return [
  'install.refused.unproven' => 'Der Abruf des Datenordners von aussen hat mit {status} geantwortet. Nur eine Abweisung, 403 oder 404, zeigt, dass er geschützt ist – darum wurde nichts gespeichert.',
  'home.grants_sub' => 'Wer von aussen Zugriff hat',
  'locale.default_says' => 'Das ändert die Adresse jeder Sammlung: Sie heisst dann /feed/{tag}/…, und neue Datensätze entstehen auf {tag}. Was schon steht, behält seine Adresse.',
  'backups.restore_explain' => 'Die Installation geht auf diesen Stand zurück. Was seitdem geschrieben wurde, bleibt als Backup „vor der Wiederherstellung“ erhalten, nicht in der laufenden Installation, und alle melden sich neu an. Wer hinein darf, bleibt wie jetzt: Ein seitdem entferntes Konto oder ein widerrufener Schlüssel bleibt draussen, und deines bleibt dir.',
  'export.size' => 'Grösse',
  'sheet.export_too_many' => 'Nichts heruntergeladen: Von diesem Konto wurden in der letzten Stunde schon dreissig Listen geholt. Bitte später noch einmal versuchen.',
  'update.refused_again' => 'Skemik {version} liess sich noch nicht automatisch einspielen: {reason}. Skemik versucht es jede Stunde erneut, es genügt also, das zu beheben. Oder die Version von Hand über diese kopieren, config.php dabei behalten. Die Daten werden beim ersten Aufruf angepasst.',
  'grant.none' => 'Keine Vollmacht – von aussen schreibt hier niemand, und lesbar ist nur, was veröffentlicht ist.',
  'grant.secret' => 'Der Schlüssel für {name}, nur jetzt sichtbar. Nach dem Schliessen ist er weg; ein verlorener Schlüssel wird neu ausgestellt.',
  'grant.reissue_hint' => 'Ein neuer Schlüssel unter diesem Namen, mit dem Angekreuzten und nicht mehr. Der bisherige gilt bis zu seinem Datum weiter, ausser er wird hier gesperrt.',
  'header.search_close' => 'Suche schliessen',
  'violation.not_called' => 'kein Datensatz, den dieses Feld annimmt, heisst „{name}“',
  'violation.called_alike' => 'mehrere Datensätze heissen „{name}“ – bitte die Adresse des gemeinten angeben',
  'media.too_large' => '„{name}“ ist grösser als {limit} – mehr nimmt dieser Server nicht an.',
];
