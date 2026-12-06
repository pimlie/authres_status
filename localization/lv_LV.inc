<?php

$labels = array();
$labels['nosignature'] = 'Nav informācijas par parakstu';
$labels['noauthresults'] = 'Paraksts atrasts, bet nav autentifikācijas rezultātu galvenes. Servera konfigurācijas problēma?';
$labels['signaturepass'] = 'Derīgs(-i) paraksts(-i) no sūtītāja domēna. Pārbaudīja ';
$labels['partialpass'] = 'Daži paraksti nav derīgi, bet vismaz viens ir derīgs sūtītāja domēnam. Pārbaudīja ';
$labels['thirdparty'] = 'Parakstījusi trešā puse: paraksts ir, bet citam domēnam, nevis sūtītāja adreses domēnam. Pārbaudīts domēnam ';
$labels['temporaryinvalid'] = 'Paraksts (īslaicīgi) nav derīgs! Pārbaudīja ';
$labels['invalidsignature'] = 'Paraksts nav derīgs! Pārbaudīja ';

$labels['for'] = 'kam';
$labels['by'] = 'no';

$labels['section_title']  = 'Autentifikācijas statuss';
$labels['column_title']  = 'Autent. rezultāts';

$labels['title_enable_column']  = 'Iespējot kolonnu';
$labels['label_enable_column']  = 'Rādīt autentifikācijas rezultātu kolonnu vēstuļu sarakstā';
$labels['label_fallback_verifier'] = 'Izmantot iekšējo DKIM pārbaudi (ja paraksts atrasts, bet nav autentifikācijas rezultātu galvenes)';

$labels['title_trusted_mtas'] = 'Uzticamie MTA';
$labels['label_trusted_mtas'] = 'Ar komatiem atdalīts uzticamo MTA authserv-id saraksts. Tiks rādīti tikai šo MTA rezultāti';

$labels['title_include_status'] = 'Rādīt tikai šādus statusus';
$labels['label_include_status1']  = 'Paraksts netika atrasts';
$labels['label_include_status2']  = 'Paraksts atrasts, bet nav autentifikācijas rezultātu galvenes';
$labels['label_include_status4']  = 'Visi paraksti izturēja pārbaudi';
$labels['label_include_status8']  = 'Vismaz viens paraksts izturēja pārbaudi';
$labels['label_include_status16']  = 'Trešās puses paraksts';
$labels['label_include_status32']  = 'Paraksta pārbaude īslaicīgi neizdevās';
$labels['label_include_status64']  = 'Paraksta pārbaude neizdevās (neatgriezeniski)';

?>
