<?php
/*
  --------------------------------------------------------------------------
  GAzie - Gestione Azienda
  Copyright (C) 2004-present - Antonio De Vincentiis Montesilvano (PE)
  (https://www.devincentiis.it)
  <https://gazie.sourceforge.net>
  --------------------------------------------------------------------------
  Questo programma e` free software;   e` lecito redistribuirlo  e/o
  modificarlo secondo i  termini della Licenza Pubblica Generica GNU
  come e` pubblicata dalla Free Software Foundation; o la versione 2
  della licenza o (a propria scelta) una versione successiva.

  Questo programma  e` distribuito nella speranza  che sia utile, ma
  SENZA   ALCUNA GARANZIA; senza  neppure  la  garanzia implicita di
  NEGOZIABILITA` o di  APPLICABILITA` PER UN  PARTICOLARE SCOPO.  Si
  veda la Licenza Pubblica Generica GNU per avere maggiori dettagli.

  Ognuno dovrebbe avere   ricevuto una copia  della Licenza Pubblica
  Generica GNU insieme a   questo programma; in caso  contrario,  si
  scriva   alla   Free  Software Foundation, 51 Franklin Street,
  Fifth Floor Boston, MA 02110-1335 USA Stati Uniti.
  --------------------------------------------------------------------------
 */
require("../../library/include/datlib.inc.php");
$admin_aziend = checkAdmin();
// primo esempio di utilizzo della moderna libreria tc-lib-pdf, al posto del monolitico TCPDF6, TCPDF 7 è un layer du tc-lib-pdf
use Com\Tecnick\Pdf\Tcpdf;
use Com\Tecnick\Pdf\Encrypt\Encrypt;

if (strlen($_GET['dp'])<4){
  exit;
} else {
  require_once("./lib.data.php");
  require_once("./lang.italian.php");
  $tesbro = gaz_dbi_get_row($gTables['tesbro'], 'id_tes', intval($_GET['id']));
  $patient=DecryptPersonalData($gTables['encrypted_personal_data'],'id_patient_bidx',$tesbro['id_con'])[0]; // l'id_patient l'ho in id_con di tesbro dell'ammissione
  // riprendo i valori del tutor criptati su custom_field
  $rs_cf=gaz_dbi_query("SELECT AES_DECRYPT(FROM_BASE64(custom_field),'".$_SESSION['aes_key']."') AS custom_field FROM ".$gTables['tesbro']." WHERE id_tes = ".$tesbro['id_tes']);
  $doc=gaz_dbi_fetch_array($rs_cf);
  $cf_array=json_decode(hex2bin($doc['custom_field']),true);
  $regime=strtolower($strScript['admin_admission.php']['regime_value'][$tesbro['tipdoc_buf']]);
  foreach ($cf_array['tutor'] as $k=>$v ) { // rivalorizzo con gli indici di immissione
    $patient['tutor_'.$k]=$v;
  }
}

if ($patient['sexper']=='F'){
  $admindes='è stata ammessa';
  if ($tesbro['tipdoc']=='HDI'){
    $admindes='viene dimessa';
  }
  $titpers='la Signora';
  $dborn='nata il';
} else {
  $admindes='è stato ammesso';
  if ($tesbro['tipdoc']=='HDI'){
    $admindes='viene dimesso';
  }
  $titpers='il Signor';
  $dborn='nato il';
}

if ($tesbro['tipdoc']=='HAD') {
  $amm_dim = 'Ammissione paziente in regime '.$regime.'.';
  $str_reg = 'in regime '.$regime;
} elseif ($tesbro['tipdoc']=='HDI'){
  $amm_dim = 'Dimissione paziente dal regime  '.$regime.'.';
  $str_reg = 'dal regime '.$regime;
}



$psw=substr($_GET['dp'],0,4);

$encrypt = new Encrypt(
  enabled: true,
  mode: 4, // 0=RC4-40, 1=RC4-128, 2=AES-128, 3=AES-256 R5, 4=AES-256 R6 (PDF 2.0, consigliato)
  permissions: ['print', 'copy','modify'], // Azioni CONSENTITE all'utente (es. solo stampa; copia e modifica bloccate)
  user_pass: $psw,                        // Password per aprire il PDF (stringa vuota = apertura libera)
  owner_pass: $psw     // Password master per sbloccare tutte le restrizioni
);

$pdf = (new \Com\Tecnick\Pdf\Tcpdf( unit: 'mm', isunicode: true, subsetfont: false, compress: true, mode: '', objEncrypt: $encrypt ))
  ->setCreator($admin_aziend['ragso1'].' '.$admin_aziend['ragso2'])
  ->setAuthor($admin_aziend['user_firstname'].' '.$admin_aziend['user_lastname'])
  ->setTitle('Ammissione')
  ->setSubject('ID');

$pdf->setPDFFilename($admin_aziend['ragso1'].'_'.$admin_aziend['ragso2'].'_AmmissioneOspite.pdf');

$fonts = [
    'titolo'  => $pdf->font->insert($pdf->pon, 'times', 'B', 10),
    'normale' => $pdf->font->insert($pdf->pon, 'times', '', 10),
    'nota'    => $pdf->font->insert($pdf->pon, 'times', 'I',10),
];
// registra il PDF sorgente (da file locale o da stringa binaria)
// Nota: setImportSourceFile verifica che il percorso sia nelle allowedPaths;
// setImportSourceData bypassa il controllo dei percorsi locali.
$sourceId = $pdf->setImportSourceData(file_get_contents('./templates/TemplateAmmissioneDimissione.pdf'));
$pageCount = $pdf->getSourcePageCount($sourceId);

// Cicla sulle pagine, importale e aggiungo testo
for ($i = 1; $i <= $pageCount; $i++) {

  // Importa la pagina i-esima e crea una pagina di destinazione con le stesse dimensioni
  $tpl = $pdf->importPage($sourceId, $i);
  $page = $pdf->addPage([
    'width'  => $pdf->toUnit($tpl->getWidth()),
    'height' => $pdf->toUnit($tpl->getHeight()),
  ]);

  // Posiziona il contenuto del PDF originale come sfondo (x=0, y=0)
  $pdf->useImportedPage($tpl, 0, 0);

  // Scrivi sopra la pagina importata
  if ($i === 1) { // solo sulla prima pagina
    $pdf->page->addContent($fonts['normale']['out']);
    $pdf->addTextCell(txt: gaz_format_date($tesbro['datemi']), posx: 157, posy: 50, width: 30, drawcell:false);
    $pdf->addTextCell(txt: gaz_format_date($tesbro['datemi']), posx: 90, posy: 119, width: 30, drawcell:false);
    $pdf->addTextCell(txt: $admin_aziend['citspe'].' ('.$admin_aziend['prospe'].')', posx: 116, posy: 51, width: 30, styles: ['all' => ['lineColor' =>'#ffffff','fillColor'=>'#ffffff']], drawcell:true);
    $pdf->addTextCell(txt: $admin_aziend['ragso1'].' '.$admin_aziend['ragso2'], posx: 134, posy: 98, width: 70, drawcell:false);
    $pdf->addTextCell(txt: $str_reg.' della struttura di  '.$admin_aziend['citspe'].' ('.$admin_aziend['prospe'].') ', posx: 23, posy: 133, width: 120, drawcell:false);
    $pdf->addTextCell(txt: $titpers.'    '.$patient['first_name'].' '.$patient['last_name'], posx: 21, posy: 142, width: 120, drawcell:false);
    $pdf->addTextCell(txt: $dborn, posx: 21, posy:154, width: 30, drawcell:false);
    $pdf->addTextCell(txt: (strlen($patient['birth_date']) == 10 ? gaz_format_date($patient['birth_date']) : ''), posx: 38, posy:154, width: 70, drawcell:false);
    $pdf->addTextCell(txt: (strlen($patient['birth_place']) > 2 ? $patient['birth_place'].' ('.$patient['birth_prov_code'].')' : ''), posx: 121, posy:154, width: 70, drawcell:false);
    $pdf->page->addContent($fonts['titolo']['out']);
    $pdf->addTextCell(txt: ( $tesbro['tipdoc'] == 'HAD' ? 'Ammissione paziente in regime ' : 'Dimissione paziente dal regime ' ).$regime.'.', posx: 35, posy: 109, width: 120, drawcell:false);
    $pdf->addTextCell(txt: $admindes , posx: 130, posy: 119, width: 120, drawcell:false);
    $pdf->page->addContent($fonts['nota']['out']);
  }
}

$rawPdf = $pdf->getOutPDFString();
$pdf->renderPDF($rawPdf);
// aggiorno il database per tracciare la stampa
$sn=basename($_SERVER['REQUEST_URI']);
gaz_dbi_query("INSERT INTO ".$gTables['hospital_pdflog']." (url,adminid) VALUES ('".$sn."', '".$_SESSION['user_name']."' )");
$pdf->Output($admin_aziend['ragso1'].'_'.$admin_aziend['ragso2'].'_AmmissioneOspite.pdf');
?>
