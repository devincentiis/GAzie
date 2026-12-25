<?php
/*
	  --------------------------------------------------------------------------
	  GAzie - Gestione Azienda
	  Copyright (C) 2004-present - Antonio De Vincentiis Montesilvano (PE)
	  (https://www.devincentiis.it)
	  <https://gazie.sourceforge.net>
	  --------------------------------------------------------------------------
	  REGISTRO DI CAMPAGNA è un modulo creato per GAzie da Antonio Germani, Massignano AP
	  Copyright (C) 2018-2023 - Antonio Germani, Massignano (AP)
	  https://www.lacasettabio.it
	  https://www.programmisitiweb.lacasettabio.it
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
	  scriva   alla   Free  Software Foundation,  Inc.,   59
	  Temple Place, Suite 330, Boston, MA 02111-1307 USA Stati Uniti.
	  --------------------------------------------------------------------------
	  # free to use, Author name and references must be left untouched  #
	  --------------------------------------------------------------------------
*/
require("../../library/include/datlib.inc.php");

$admin_aziend=checkAdmin();

if (!ini_get('safe_mode')){ //se me lo posso permettere...
    ini_set('memory_limit','128M');
    gaz_set_time_limit (0);
}

function getMovements($date_ini,$date_fin,$type){
	global $gTables,$admin_aziend;
    $m=array();
	if ($type == "di campagna"){
		$where="mostra_qdc = '1' AND type_mov = '1' AND datreg BETWEEN $date_ini AND $date_fin AND ". $gTables['movmag'] .".id_rif >= ". $gTables['movmag'] .".id_mov" ;
	} else {
		//$where="mostra_qdc = '1' AND ". $gTables['movmag'].".operat = '1' AND datreg BETWEEN $date_ini AND $date_fin AND ". $gTables['movmag'] .".id_rif >= ". $gTables['movmag'] .".id_mov" ;
		$where="mostra_qdc = '1' AND ". $gTables['movmag'].".operat = '1' AND datreg BETWEEN $date_ini AND $date_fin AND good_or_service = 0" ;

	}
	$what=$gTables['movmag'].".*, ".
      $gTables['caumag'].".codice, ".$gTables['caumag'].".descri, ".
      $gTables['anagra'].".ragso1, ".$gTables['anagra'].".ragso2, ".
      $gTables['anagra'].".custom_field AS operatore_custom_field, ".
      $gTables['artico'].".codice, ".$gTables['artico'].".descri AS desart, ".
      $gTables['artico'].".unimis, ".$gTables['artico'].".scorta, ".
      $gTables['artico'].".catmer, ".$gTables['artico'].".perc_N, ".
      $gTables['artico'].".perc_P, ".$gTables['artico'].".perc_K, ".
      $gTables['artico'].".mostra_qdc, ".$gTables['artico'].".classif_amb, ".
      $gTables['artico'].".id_reg, ".$gTables['artico'].".license_class, ".
      $gTables['artico'].".dose_massima, ".$gTables['artico'].".tempo_sospensione ";
	$table=$gTables['movmag']." LEFT JOIN ".$gTables['caumag']." ON (".$gTables['movmag'].".caumag = ".$gTables['caumag'].".codice)
			LEFT JOIN ".$gTables['anagra']." ON (".$gTables['anagra'].".id = ".$gTables['movmag'].".clfoco)
		   LEFT JOIN ".$gTables['artico']." ON (".$gTables['movmag'].".artico = ".$gTables['artico'].".codice)";
	$rs=gaz_dbi_dyn_query ($what,$table,$where, 'datreg ASC, tipdoc ASC, campo_impianto ASC, operat DESC, id_mov ASC');
	while ($r = gaz_dbi_fetch_array($rs)) {
		$m[] = $r;
	}
	return $m;
}

$luogo_data=$admin_aziend['citspe'].", lì ";
$gazTimeFormatter->setPattern('dd MMMM yyyy');
if (isset($_GET['ds'])) {
   $giosta = substr($_GET['ds'],0,2);
   $messta = substr($_GET['ds'],2,2);
   $annsta = substr($_GET['ds'],4,4);
   $utssta= mktime(0,0,0,$messta,$giosta,$annsta);
   $luogo_data .= ucwords($gazTimeFormatter->format(new DateTime($annsta.'-'.$messta.'-'.$giosta)));
} else {
   $luogo_data .= ucwords($gazTimeFormatter->format(new DateTime()));
}
$giori = substr($_GET['ri'],0,2);
$mesri = substr($_GET['ri'],2,2);
$annri = substr($_GET['ri'],4,4);
$utsri= mktime(0,0,0,$mesri,$giori,$annri);
$giorf = substr($_GET['rf'],0,2);
$mesrf = substr($_GET['rf'],2,2);
$annrf = substr($_GET['rf'],4,4);
$utsrf= mktime(0,0,0,$mesrf,$giorf,$annrf);
$type = substr($_GET['type'],0,11);
$gazTimeFormatter->setPattern('yyyyMMdd');
$result=getMovements($gazTimeFormatter->format(new DateTime('@'.$utsri)),$gazTimeFormatter->format(new DateTime('@'.$utsrf)),$type);

require("../../config/templates/report_template_qc.php");
$gazTimeFormatter->setPattern('dd MMMM yyyy');
if ($type=="di campagna"){
	$title = array('luogo_data'=>$luogo_data,
	'title'=>"Registro ". $type ." dal ". $gazTimeFormatter->format(new DateTime('@'.$utsri))." al ".$gazTimeFormatter->format(new DateTime('@'.$utsrf)),
	'hile'=>array(array('lun' => 17,'nam'=>'Data att.'),
				 array('lun' => 35,'nam'=>'Causale'),
				 array('lun' => 12,'nam'=>'Campo'),
				 array('lun' => 10,'nam'=>'ha'),
				 array('lun' => 38,'nam'=>'Coltura'),
				 array('lun' => 58,'nam'=>'Prodotto'),
				 array('lun' => 6,'nam'=>'Cl.'),
				 array('lun' => 8,'nam'=>'U.M.'),
				 array('lun' => 13,'nam'=>'Q.tà'),
				 array('lun' => 13,'nam'=>'Acqua'),
				 array('lun' => 28,'nam'=>'Avversità'),
				 array('lun' => 18,'nam'=>'Operat.'),
				 array('lun' => 30,'nam'=>'Annotazioni')
				)
	);
} else {
	$title = array('luogo_data'=>$luogo_data,
	   'title'=>"Registro ". $type ." dei prodotti agricoli dal ".$gazTimeFormatter->format(new DateTime('@'.$utsri))." al ".$gazTimeFormatter->format(new DateTime('@'.$utsrf)),
	   'hile'=>array(array('lun' => 20,'nam'=>'Data Reg.'),
					 array('lun' => 36,'nam'=>'Causale'),
					 array('lun' => 83,'nam'=>'Articolo'),
					 array('lun' => 22,'nam'=>'Lotto'),
					 array('lun' => 56,'nam'=>'Rif.Documento'),
					 array('lun' => 20,'nam'=>'Rag. sociale'),
					 array('lun' => 10,'nam'=>'U.M.'),
					 array('lun' => 15,'nam'=>'Quantità')
					)
	);
}

// Antonio Germani - Esportazione parallela Quaderno di campagna per files csv e json
$csvHandle = null;
$jsonHandle = null;
$jsonFirstRow = true;

$exportToken = '';
$exportBaseName = '';
$exportCsvPath = '';
$exportJsonPath = '';
$exportPdfPath = '';

if ($type == "di campagna" && sizeof($result) > 0 &&
    session_status() === PHP_SESSION_ACTIVE) {

    $exportToken = bin2hex(random_bytes(16));

    $exportBaseName = 'quaderno_campagna_' .
                      date('Ymd', $utsri) . '_' .
                      date('Ymd', $utsrf);

    // Cartella privata dedicata alle esportazioni QDC
	$exportDir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) .
				 DIRECTORY_SEPARATOR .
				 'gazie_qdc_' . substr(sha1(__DIR__), 0, 16);

	if (!is_dir($exportDir)) {
		@mkdir($exportDir, 0700, true);
	}

	if (is_dir($exportDir) && is_writable($exportDir)) {
		@chmod($exportDir, 0700);
	}
	
	// Antonio Germani - Pulizia vecchie esportazioni QDC
	$now = time();

	// Pulizia dei riferimenti scaduti in sessione
	if (isset($_SESSION['qdc_exports']) &&
		is_array($_SESSION['qdc_exports'])) {

		foreach ($_SESSION['qdc_exports'] as $oldToken => $oldExport) {

			if (empty($oldExport['expires']) ||
				$oldExport['expires'] < $now) {

				foreach (array('csv_path', 'json_path', 'pdf_path') as $key) {

					if (!empty($oldExport[$key])) {

						$oldPath = $oldExport[$key];

						if (dirname($oldPath) === $exportDir &&
							strpos(basename($oldPath), 'gazie_qdc_') === 0 &&
							is_file($oldPath)) {

							@unlink($oldPath);
						}
					}
				}

				unset($_SESSION['qdc_exports'][$oldToken]);
			}
		}
	}

	// Pulizia di eventuali file orfani più vecchi di un'ora
	$oldFiles = glob($exportDir . DIRECTORY_SEPARATOR . 'gazie_qdc_*');

	if (is_array($oldFiles)) {

		foreach ($oldFiles as $oldFile) {

			if (is_file($oldFile) &&
				filemtime($oldFile) < ($now - 3600)) {

				@unlink($oldFile);
			}
		}
	}
	// Fine pulizia vecchie esportazioni QDC

    $exportCsvPath = $exportDir . DIRECTORY_SEPARATOR .
                     'gazie_qdc_' . $exportToken . '.csv';

    $exportJsonPath = $exportDir . DIRECTORY_SEPARATOR .
                      'gazie_qdc_' . $exportToken . '.json';
					  
	$exportPdfPath = $exportDir . DIRECTORY_SEPARATOR .
                 'gazie_qdc_' . $exportToken . '.pdf';				  

    $csvHandle = @fopen($exportCsvPath, 'wb');
	$jsonHandle = @fopen($exportJsonPath, 'wb');

	if (is_resource($csvHandle)) {
		@chmod($exportCsvPath, 0600);
	}

	if (is_resource($jsonHandle)) {
		@chmod($exportJsonPath, 0600);
	}

    if (!is_resource($csvHandle) || !is_resource($jsonHandle)) {

        if (is_resource($csvHandle)) {
            fclose($csvHandle);
        }

        if (is_resource($jsonHandle)) {
            fclose($jsonHandle);
        }

        @unlink($exportCsvPath);
        @unlink($exportJsonPath);

        $csvHandle = null;
        $jsonHandle = null;
        $exportToken = '';

    } else {

        $exportHeaders = array(
            'id_movimento',
            'data_attivita',
            'data_registrazione',
            'codice_causale',
            'causale',
            'codice_campo',
            'descrizione_campo',
            'zona_vulnerabile',
            'superficie_ha',
            'id_coltura',
            'coltura',
            'fase_fenologica',
            'codice_articolo',
            'descrizione_articolo',
            'numero_registrazione',
            'prodotto_ufficiale',
            'impresa_titolare',
            'scadenza_autorizzazione',
            'sostanze_attive',
            'formulazione',
            'attivita_fitofarmaco',
            'quantita_prodotto',
            'unita_misura',
            'acqua_diluizione',
            'unita_acqua',
            'avversita',
            'classe_ambientale',
            'operatore',
            'patentino_numero',
            'patentino_scadenza',
            'dose_massima_prodotto',
            'tempo_sospensione',
            'annotazioni',
            'percentuale_N',
            'percentuale_P',
            'percentuale_K',
			'tipo_utilizzo_regolamento',
			'ora_inizio',
			'identificazione_area_aziendale',
			'id_unita_fondiaria_pac',
			'metodo_identificazione_alternativo',
			'superficie_trattata_ha',
			'superficie_trattata_mq',
			'volume_trattato_mc',
			'frazione_area_trattata',
			'dose_applicata',
			'unita_dose',
			'codice_eppo',
			'fase_bbch',
			'quantita_sementi_trattate',
			'unita_sementi_trattate',
			'lotto_sementi'
        );
		// BOM UTF-8 per il corretto riconoscimento dei caratteri in Excel
		fwrite($csvHandle, "\xEF\xBB\xBF");
        fputcsv($csvHandle, $exportHeaders, ',', '"', '\\');

        $jsonPeriodo = json_encode(array(
            'dal' => date('Y-m-d', $utsri),
            'al'  => date('Y-m-d', $utsrf)
        ));

        fwrite(
            $jsonHandle,
            '{"documento":"quaderno_di_campagna",' .
            '"periodo":' . $jsonPeriodo . ',' .
            '"operazioni":['
        );
    }
}
// Fine apertura esportazioni


$pdf = new Report_template('L','mm','A4',true,'UTF-8',false,true);
$pdf->setVars($admin_aziend,$title);
$pdf->SetTopMargin(42);
$pdf->SetleftMargin(6);
$pdf->SetFooterMargin(20);
$pdf->AddPage('L');
$pdf->SetFont('helvetica','',9);
if (sizeof($result) > 0 AND $type=="di campagna") {
	foreach($result as $key => $row)	{

		$res = gaz_dbi_get_row ($gTables['campi'], 'codice', $row['campo_impianto']);// Antonio Germani carico il campo
		if (!isset($res)){
			$row['campo_impianto']="-";
		}
		$datadoc = substr($row['datdoc'],8,2).'-'.substr($row['datdoc'],5,2).'-'.substr($row['datdoc'],0,4);
		$datareg = substr($row['datreg'],8,2).'-'.substr($row['datreg'],5,2).'-'.substr($row['datreg'],0,4);
		$movQuanti = $row['quanti']*$row['operat'];
		$pdf->Cell(17,6,$datadoc,1,0,'C');
		$pdf->Cell(35,6,$row['descri'],1, 0, 'l', 0, '', 1);

		if (isset($res['zona_vulnerabile']) AND $res['zona_vulnerabile']==0){
			$pdf->Cell(12,6,substr($row['campo_impianto'],0,5),1,0,'L',0,'',1);
		} else {
			$pdf->Cell(12,6,substr($row['campo_impianto']." ZVN",0,5),1,0,'L',0,'',1);
		}
		// Antonio Germani Inserisco superficie e coltura
		$pdf->Cell(10,6,str_replace('.', ',',($res)?$res['ricarico']:0),1,0,'L',0,'',1);
		$res4 = gaz_dbi_get_row($gTables['camp_colture'], 'id_colt', ($res)?$res['id_colture']:0);
		$fase = "";
		$faseFenologicaExport = "";

		$fase = "";
		$faseFenologicaExport = "";

		if ($data = json_decode($row['custom_field'], true)) {
			if (isset($data['camp']) &&
				is_array($data['camp']) &&
				isset($data['camp']['fase_fenologica']) &&
				strlen($data['camp']['fase_fenologica']) > 0) {

				$faseFenologicaExport = $data['camp']['fase_fenologica'];
				$fase = " >> " . $faseFenologicaExport;
			}
		}
		$pdf->Cell(38,6,substr(($res4)?$res4['nome_colt'].$fase:'',0,40),1,0,'L',0,'',1);
		// fine inserisco superficie, coltura

		$pdf->Cell(58,6,$row['artico'].' - '.$row['desart'], 1, 0, 'l', 0, '', 1);
		If ($row['classif_amb']==0){$pdf->Cell(6,6,"Nc",1);}
		If ($row['classif_amb']==1){$pdf->Cell(6,6,"Xi",1);}
		If ($row['classif_amb']==2){$pdf->Cell(6,6,"Xn",1);}
		If ($row['classif_amb']==3){$pdf->Cell(6,6,"T",1);}
		If ($row['classif_amb']==4){$pdf->Cell(6,6,"T+",1);}
		If ($row['classif_amb']==5){$pdf->Cell(6,6,"Pa",1);}
		$pdf->Cell(8,6,$row['unimis'],1,0,'C');
		$pdf->Cell(13,6,gaz_format_quantity($row["quanti"],1,$admin_aziend['decimal_quantity']),1, 0, 'l', 0, '', 1);
		
		$quantitaAcqua = null;
		$unimis_acqua = '';
		if ($row['id_rif']>$row['id_mov']){

			$acqua = gaz_dbi_get_row($gTables['movmag'], 'id_mov', $row['id_rif']);
			$unimis_acqua = gaz_dbi_get_row($gTables['artico'], 'codice', $acqua['artico'])['unimis'];
			$quantitaAcqua = $acqua['quanti'];
			$pdf->Cell(13,6,$unimis_acqua. " ".gaz_format_quantity($acqua['quanti'],1,$admin_aziend['decimal_quantity']),1,0,'L',0,'',1);
		} else {
			$pdf->Cell(13,6,"",1,0,'L',0,'',1);
		}

		$res3 = gaz_dbi_get_row($gTables['camp_avversita'], 'id_avv', $row['id_avversita']);
		$pdf->Cell(28,6,($res3)?$res3['nome_avv']:'',1, 0, 'l', 0, '', 1);

		$operatoreNome = '';
		$operatoreCustomField = '';

		if ($row['clfoco'] > 0) {

			$operatoreNome = $row['ragso1'] . ' ' . $row['ragso2'];

			$operatoreCustomField = isset($row['operatore_custom_field'])
									? $row['operatore_custom_field'] : '';

			$pdf->Cell(18,6,$operatoreNome,1,0,'l',0,'',1);

		} else {

			$res2 = gaz_dbi_get_row(
				$gTables['admin'],
				'user_name',
				$row['adminid']
			);

			if ($res2) {

				$operatoreNome = $res2['user_lastname'] . ' ' .
								 $res2['user_firstname'];

				if (!empty($res2['id_anagra'])) {

					$anagraOperatore = gaz_dbi_get_row(
						$gTables['anagra'],
						'id',
						$res2['id_anagra']
					);

					if ($anagraOperatore) {
						$operatoreCustomField = $anagraOperatore['custom_field'];
					}
				}
			}

			$pdf->Cell(18,6,$operatoreNome,1,0,'l',0,'',1);
		}

		$patentinoNumero = '';
		$patentinoScadenza = '';

		if (!empty($operatoreCustomField)) {

			$datiOperatore = json_decode($operatoreCustomField, true);

			if (isset($datiOperatore['camp']) &&
				is_array($datiOperatore['camp'])) {

				$patentinoNumero = isset($datiOperatore['camp']['numero'])
								   ? $datiOperatore['camp']['numero'] : '';

				$patentinoScadenza = isset($datiOperatore['camp']['scadenza'])
									 ? $datiOperatore['camp']['scadenza'] : '';
			}
		} else {
		/* Antonio Germani - trasformo admin in cognome e nome e lo stampo */
		$res2 = gaz_dbi_get_row ($gTables['admin'], 'user_name', $row['adminid'] );
		$pdf->Cell(18,6,$res2['user_lastname']." ".$res2['user_firstname'],1, 0, 'l', 0, '', 1);
		/* Antonio Germani FINE trasformo nome utente login in cognome e nome */
		}
		if ($row['perc_N']>0){
			$row['desdoc']="NPK=".intval($row['perc_N'])."-".intval($row['perc_P'])."-".intval($row['perc_K'])." ".$row['desdoc'];
		}
		$pdf->Cell(30,6,$row['desdoc'],1, 1, 'l', 0, '', 1);
		
		// Antonio Germani - Scrittura parallela CSV e JSON
		if (is_resource($csvHandle) && is_resource($jsonHandle)) {

			// Recupero dati ministeriali del prodotto, quando disponibili
			$fitofarmaco = false;

			if (!empty($row['id_reg'])) {
				$fitofarmaco = gaz_dbi_get_row(
					'gaz_camp_fitofarmaci',
					'NUMERO_REGISTRAZIONE',
					$row['id_reg']
				);
			}

			// Stessa classificazione ambientale mostrata nel PDF
			$classificazioneAmbientale = '';

			switch ((int)$row['classif_amb']) {
				case 0: $classificazioneAmbientale = 'Nc'; break;
				case 1: $classificazioneAmbientale = 'Xi'; break;
				case 2: $classificazioneAmbientale = 'Xn'; break;
				case 3: $classificazioneAmbientale = 'T'; break;
				case 4: $classificazioneAmbientale = 'T+'; break;
				case 5: $classificazioneAmbientale = 'Pa'; break;
			}

			// Informazioni già recuperate per il PDF
			$campoDescrizione = ($res && isset($res['descri']))
								? $res['descri'] : '';

			$zonaVulnerabile = ($res && isset($res['zona_vulnerabile']))
							   ? (int)$res['zona_vulnerabile'] : null;

			$superficie = ($res && isset($res['ricarico']))
						  ? (float)$res['ricarico'] : 0;

			$colturaId = ($res4 && isset($res4['id_colt']))
						 ? (int)$res4['id_colt'] : null;

			$colturaNome = ($res4 && isset($res4['nome_colt']))
						   ? $res4['nome_colt'] : '';

			$avversitaNome = ($res3 && isset($res3['nome_avv']))
							 ? $res3['nome_avv'] : '';

			$numeroRegistrazione = ($fitofarmaco &&
									isset($fitofarmaco['NUMERO_REGISTRAZIONE']))
								   ? $fitofarmaco['NUMERO_REGISTRAZIONE']
								   : (!empty($row['id_reg']) ? $row['id_reg'] : '');
								   
			// Dati specifici del Regolamento UE 2023/564
			$tipoUtilizzoNormativo = null;
			$oraInizio = null;

			$identificazioneAreaAziendale = '';

			$idUnitaFondiariaPac = null;
			$metodoIdentificazioneAlternativo = null;

			$superficieTrattataHa = null;
			$superficieTrattataMq = null;
			$volumeTrattatoMc = null;
			$frazioneAreaTrattata = null;

			$doseApplicata = null;
			$unitaDose = '';

			$codiceEppo = null;
			$faseBbch = null;

			$quantitaSementiTrattate = null;
			$unitaSementiTrattate = null;
			$lottoSementi = null;

			// Identificazione interna del campo GAzie
			if (!empty($row['campo_impianto'])) {

				$identificazioneAreaAziendale =
					'Campo ' . $row['campo_impianto'] . ' - ' .
					$campoDescrizione;
			}

			// Elaborazione specifica dei prodotti fitosanitari
			if (!empty($row['id_reg'])) {

				$nomeCampoNorm = mb_strtolower($campoDescrizione, 'UTF-8');

				$isAmbienteChiuso = (
					mb_strpos($nomeCampoNorm, 'serra') !== false
				);

				if ($isAmbienteChiuso) {

					$tipoUtilizzoNormativo = 'TRATTAMENTO_AMBIENTI_CHIUSI';

					// La superficie GAzie è espressa in ettari.
					// Conversione in metri quadrati.
					if ($superficie > 0) {
						$superficieTrattataMq = $superficie * 10000;
						$frazioneAreaTrattata = 1.0;
					}

				} elseif (!empty($row['campo_impianto'])) {

					$tipoUtilizzoNormativo = 'TRATTAMENTO_SUPERFICI';

					if ($superficie > 0) {
						$superficieTrattataHa = (float)$superficie;
						$frazioneAreaTrattata = 1.0;
					}
				}

				// Normalizzazione della quantità del prodotto
				// nelle unità previste dal regolamento.
				$unitaProdotto = mb_strtolower(
					trim($row['unimis']),
					'UTF-8'
				);

				$quantitaProdottoNorm = null;
				$unitaProdottoNorm = '';

				switch ($unitaProdotto) {

					case 'kg':
						$quantitaProdottoNorm = (float)$row['quanti'];
						$unitaProdottoNorm = 'kg';
						break;

					case 'g':
						$quantitaProdottoNorm = (float)$row['quanti'] / 1000;
						$unitaProdottoNorm = 'kg';
						break;

					case 'l':
					case 'lt':
						$quantitaProdottoNorm = (float)$row['quanti'];
						$unitaProdottoNorm = 'l';
						break;

					case 'ml':
						$quantitaProdottoNorm = (float)$row['quanti'] / 1000;
						$unitaProdottoNorm = 'l';
						break;
				}

				// Calcolo della dose effettivamente applicata.
				if ($quantitaProdottoNorm !== null &&
					$quantitaProdottoNorm > 0) {

					if ($tipoUtilizzoNormativo === 'TRATTAMENTO_SUPERFICI'
						&& $superficieTrattataHa > 0) {

						$doseApplicata = round(
							$quantitaProdottoNorm / $superficieTrattataHa,
							6
						);

						$unitaDose = $unitaProdottoNorm . '/ha';

					} elseif (
						$tipoUtilizzoNormativo === 'TRATTAMENTO_AMBIENTI_CHIUSI'
						&& $superficieTrattataMq > 0
					) {

						$doseApplicata = round(
							$quantitaProdottoNorm / $superficieTrattataMq,
							8
						);

						$unitaDose = $unitaProdottoNorm . '/m2';
					}
				}

				// Il codice BBCH viene valorizzato solo se
				// la fase registrata è espressa numericamente.
				if ($faseFenologicaExport !== '' &&
					preg_match('/^[0-9]{2,3}$/', trim($faseFenologicaExport))) {

					$faseBbch = trim($faseFenologicaExport);
				}
			}

			// Fine dati Regolamento UE 2023/564					   

			// Un'unica struttura alimenta entrambi i formati
			$exportRow = array(

				'id_movimento' => (int)$row['id_mov'],
				'data_attivita' => $row['datdoc'],
				'data_registrazione' => $row['datreg'],
				'codice_causale' => (int)$row['caumag'],
				'causale' => $row['descri'],
				'codice_campo' => $row['campo_impianto'],
				'descrizione_campo' => $campoDescrizione,
				'zona_vulnerabile' => $zonaVulnerabile,
				'superficie_ha' => $superficie,
				'id_coltura' => $colturaId,
				'coltura' => $colturaNome,
				'fase_fenologica' => ($faseFenologicaExport !== '')
									 ? $faseFenologicaExport : null,

				'codice_articolo' => $row['artico'],
				'descrizione_articolo' => $row['desart'],
				'numero_registrazione' => $numeroRegistrazione,

				'prodotto_ufficiale' => ($fitofarmaco && isset($fitofarmaco['PRODOTTO']))
										? $fitofarmaco['PRODOTTO'] : '',

				'impresa_titolare' => ($fitofarmaco && isset($fitofarmaco['IMPRESA']))
									  ? $fitofarmaco['IMPRESA'] : '',

				'scadenza_autorizzazione' => ($fitofarmaco && isset($fitofarmaco['SCADENZA_AUTORIZZAZIONE']))
											 ? $fitofarmaco['SCADENZA_AUTORIZZAZIONE'] : '',

				'sostanze_attive' => ($fitofarmaco && isset($fitofarmaco['SOSTANZE_ATTIVE']))
									 ? $fitofarmaco['SOSTANZE_ATTIVE'] : '',

				'formulazione' => ($fitofarmaco && isset($fitofarmaco['DESCRIZIONE_FORMULAZIONE']))
								  ? $fitofarmaco['DESCRIZIONE_FORMULAZIONE'] : '',

				'attivita_fitofarmaco' => ($fitofarmaco && isset($fitofarmaco['ATTIVITA']))
										 ? $fitofarmaco['ATTIVITA'] : '',

				'quantita_prodotto' => (float)$row['quanti'],
				'unita_misura' => $row['unimis'],
				'acqua_diluizione' => $quantitaAcqua,
				'unita_acqua' => $unimis_acqua,
				'avversita' => $avversitaNome,
				'classe_ambientale' => $classificazioneAmbientale,
				'operatore' => $operatoreNome,
				'patentino_numero' => $patentinoNumero,
				'patentino_scadenza' => $patentinoScadenza,
				'dose_massima_prodotto' => (float)$row['dose_massima'],
				'tempo_sospensione' => (int)$row['tempo_sospensione'],
				'annotazioni' => $row['desdoc'],
				'percentuale_N' => (float)$row['perc_N'],
				'percentuale_P' => (float)$row['perc_P'],
				'percentuale_K' => (float)$row['perc_K'],
				'tipo_utilizzo_regolamento' => $tipoUtilizzoNormativo,
				'ora_inizio' => $oraInizio,
				'identificazione_area_aziendale' => $identificazioneAreaAziendale,
				'id_unita_fondiaria_pac' => $idUnitaFondiariaPac,
				'metodo_identificazione_alternativo' => $metodoIdentificazioneAlternativo,
				'superficie_trattata_ha' => $superficieTrattataHa,
				'superficie_trattata_mq' => $superficieTrattataMq,
				'volume_trattato_mc' => $volumeTrattatoMc,
				'frazione_area_trattata' => $frazioneAreaTrattata,
				'dose_applicata' => $doseApplicata,
				'unita_dose' => $unitaDose,
				'codice_eppo' => $codiceEppo,
				'fase_bbch' => $faseBbch,
				'quantita_sementi_trattate' => $quantitaSementiTrattate,
				'unita_sementi_trattate' => $unitaSementiTrattate,
				'lotto_sementi' => $lottoSementi
			);

			// Scrittura della riga CSV
			fputcsv($csvHandle, array_values($exportRow), ',', '"', '\\');

			// Scrittura del record JSON
			$jsonRecord = json_encode(
				$exportRow,
				JSON_UNESCAPED_UNICODE |
				JSON_UNESCAPED_SLASHES |
				JSON_INVALID_UTF8_SUBSTITUTE
			);

			if ($jsonRecord !== false) {

				if (!$jsonFirstRow) {
					fwrite($jsonHandle, ',');
				}

				fwrite($jsonHandle, $jsonRecord);
				$jsonFirstRow = false;
			}
		}
		// Fine scrittura parallela

		$colonna="1";
	}
	
	// Antonio Germani - Chiusura esportazioni

	if (is_resource($csvHandle)) {
		fclose($csvHandle);
		$csvHandle = null;
	}

	if (is_resource($jsonHandle)) {
		fwrite($jsonHandle, ']}');
		fclose($jsonHandle);
		$jsonHandle = null;
	}

	// Riferimenti ai file per il successivo download
	if ($exportToken !== '' &&
		file_exists($exportCsvPath) &&
		file_exists($exportJsonPath) &&
		session_status() === PHP_SESSION_ACTIVE) {

		if (!isset($_SESSION['qdc_exports']) ||
			!is_array($_SESSION['qdc_exports'])) {
			$_SESSION['qdc_exports'] = array();
		}

		$_SESSION['qdc_exports'][$exportToken] = array(
			'csv_path' => $exportCsvPath,
			'json_path' => $exportJsonPath,
			'csv_name' => $exportBaseName . '.csv',
			'json_name' => $exportBaseName . '.json',
			'expires' => time() + 3600
		);
	}

	// Fine esportazioni
	
}
if (sizeof($result) > 0 AND $type=="di carico") {
	foreach ($result AS $key => $row) {
		$datadoc = substr($row['datdoc'],8,2).'-'.substr($row['datdoc'],5,2).'-'.substr($row['datdoc'],0,4);
		$datareg = substr($row['datreg'],8,2).'-'.substr($row['datreg'],5,2).'-'.substr($row['datreg'],0,4);
		$movQuanti = $row['quanti']*$row['operat'];
		$pdf->Cell(20,3,$datareg,1,0,'C');
		$pdf->Cell(36,3,$row['caumag'].'-'.substr($row['descri'],0,25),1, 0, 'l', 0, '', 1);
		$pdf->Cell(83,3,$row['artico'].' - '.substr($row['desart'],0,70),1, 0, 'l', 0, '', 1);
		$pdf->Cell(22,3,substr($row['id_lotmag'],-20),1, 0, 'l', 0, '', 1); // L'identificatore lotto, se troppo lungo, viene accorciato agli ultimi 15 caratteri
		$pdf->Cell(56,3,$row['desdoc'].' del '.$datadoc,1, 0, 'l', 0, '', 1);
		$pdf->Cell(20,3,substr($row['ragso1'].' '.$row['ragso2'],0,30),1, 0, 'l', 0, '', 1);
		$pdf->Cell(10,3,$row['unimis'],1,0,'C');
		$pdf->Cell(15,3,gaz_format_quantity($movQuanti,1,$admin_aziend['decimal_quantity']),1,1,'R');
	}
}
// Antonio Germani - Anteprima PDF e download Quaderno di campagna

if ($type == "di campagna" &&
    $exportToken !== '' &&
    $exportPdfPath !== '' &&
    isset($_SESSION['qdc_exports'][$exportToken])) {

    // Salvo il PDF nella stessa cartella temporanea degli altri documenti
    $pdf->Output($exportPdfPath, 'F');
	@chmod($exportPdfPath, 0600);

    if (is_file($exportPdfPath) && filesize($exportPdfPath) > 0) {

        // Completo i riferimenti dell'esportazione in sessione
        $_SESSION['qdc_exports'][$exportToken]['pdf_path'] = $exportPdfPath;
        $_SESSION['qdc_exports'][$exportToken]['pdf_name'] = $exportBaseName . '.pdf';

        $downloadBase = 'download_qdc.php?token=' . rawurlencode($exportToken);

        $urlPDF = htmlspecialchars($downloadBase . '&file=pdf', ENT_QUOTES, 'UTF-8');
        $urlCSV = htmlspecialchars($downloadBase . '&file=csv', ENT_QUOTES, 'UTF-8');
        $urlJSON = htmlspecialchars($downloadBase . '&file=json', ENT_QUOTES, 'UTF-8');

        echo '<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Quaderno di campagna</title>
<style>
    body {
        margin: 0;
        padding: 10px;
        font-family: Arial, sans-serif;
        background: #f3f4f6;
    }
    .qdc-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
        padding: 10px;
        margin-bottom: 10px;
        background: white;
        border: 1px solid #ddd;
        border-radius: 5px;
    }
    .qdc-button {
        display: inline-block;
        padding: 10px 16px;
        border-radius: 4px;
        text-decoration: none;
        color: white;
        font-weight: bold;
        font-size: 14px;
        border: none;
        cursor: pointer;
    }
    .qdc-csv { background: #27864b; }
    .qdc-json { background: #3978ad; }
    .qdc-sian {
        background: #999;
        cursor: not-allowed;
    }
    .qdc-preview {
        width: 100%;
        height: calc(100vh - 85px);
        border: 1px solid #ccc;
        background: white;
    }
</style>
</head>
<body>

<div class="qdc-toolbar">
    <a class="qdc-button qdc-csv" href="' . $urlCSV . '">
        Scarica CSV
    </a>

    <a class="qdc-button qdc-json" href="' . $urlJSON . '">
        Scarica JSON
    </a>

    <button class="qdc-button qdc-sian" disabled
        title="Funzionalità in preparazione">
        QDCA AGEA-SIAN
    </button>
</div>

<iframe class="qdc-preview"
    src="' . $urlPDF . '"
    title="Anteprima Quaderno di campagna">
</iframe>

</body>
</html>';

        exit;
    }
}

// Per il registro di carico o in caso di mancata esportazione
// mantengo il comportamento originale.
$pdf->Output();
?>
