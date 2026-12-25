<?php
/*
	  --------------------------------------------------------------------------
	  GAzie - Gestione Azienda
	  Copyright (C) 2004-present - Antonio De Vincentiis Montesilvano (PE)
	  (https://www.devincentiis.it)
	  <https://gazie.sourceforge.net>
	  --------------------------------------------------------------------------
	  REGISTRO DI CAMPAGNA è un modulo creato per GAzie da Antonio Germani, Massignano AP
	  Copyright (C) 2018-present - Antonio Germani, Massignano (AP)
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
// >> Creazione del file .txt di upload per il SIAN <<

require("../../library/include/datlib.inc.php");
require ("../../modules/magazz/lib.function.php");
if (!ini_get('safe_mode')){ //se me lo posso permettere...
    ini_set('memory_limit','128M');
    gaz_set_time_limit (0);
}

$admin_aziend=checkAdmin();
$id_sian = gaz_dbi_get_row($gTables['company_config'], 'var', 'id_sian');

// Configurazione Web Service SIAN: l'attivazione dipende da username, password e CUAA.
$cfgWsUsername = gaz_dbi_get_row($gTables['company_config'], 'var', 'ws_sian_username');
$cfgWsCuaa = gaz_dbi_get_row($gTables['company_config'], 'var', 'ws_sian_cuaa');
$ws_sian_username = is_array($cfgWsUsername) ? (string)($cfgWsUsername['val'] ?? '') : '';
$ws_sian_cuaa = is_array($cfgWsCuaa) ? (string)($cfgWsCuaa['val'] ?? '') : '';
$rsdecWs = gaz_dbi_query(
    "SELECT AES_DECRYPT(FROM_BASE64(val),'" . $_SESSION['aes_key'] . "')
" .
    "FROM " . $gTables['company_config'] . " WHERE var = 'ws_sian_password'"
);
$rdecWs = $rsdecWs ? gaz_dbi_fetch_row($rsdecWs) : null;
$ws_sian_password = (is_array($rdecWs) && !empty($rdecWs[0])) ? htmlspecialchars_decode($rdecWs[0]) : '';

// Token condiviso con getfilesian.php per registrare la scelta TXT dalla schermata di generazione.
if (empty($_SESSION['sian_file_channel_csrf'])) {
    $_SESSION['sian_file_channel_csrf'] = bin2hex(random_bytes(32));
}
$sianChannelCsrf = $_SESSION['sian_file_channel_csrf'];

if ($handle = opendir(DATA_DIR.'files/'.$admin_aziend['codice'].'/sian/')){
   while (false !== ($file = readdir($handle))){
       $prevfiles[]=$file;
   }
   closedir($handle);
}

if (!isset ($id_sian) or intval($id_sian['val']==0)){
echo "errore manca id sian. Per utilizzare questa gestione file SIAN è necessario inserire il proprio codice identificativo in configurazione azienda";
die;}

function getMovements($date_ini,$date_fin)
    {
        global $gTables,$admin_aziend;
        $m=array();
        $where="datdoc BETWEEN $date_ini AND $date_fin";
        $what=$gTables['movmag'].".*, ".
              $gTables['camp_mov_sian'].".*, ".
			  $gTables['artico'].".SIAN, ".
			  $gTables['anagra'].".ragso1, ".$gTables['anagra'].".id_SIAN, ".
			  $gTables['clfoco'].".id_anagra, ".
			  $gTables['rigdoc'].".id_tes, ".
			  $gTables['tesdoc'].".numdoc, ".
			  $gTables['lotmag'].".identifier, ".
			  $gTables['camp_artico'].".* ";
        $table=$gTables['movmag']." LEFT JOIN ".$gTables['camp_mov_sian']." ON (".$gTables['movmag'].".id_mov = ".$gTables['camp_mov_sian'].".id_movmag)
               LEFT JOIN ".$gTables['clfoco']." ON (".$gTables['movmag'].".clfoco = ".$gTables['clfoco'].".codice)
			   LEFT JOIN ".$gTables['camp_artico']." ON (".$gTables['movmag'].".artico = ".$gTables['camp_artico'].".codice)
               LEFT JOIN ".$gTables['artico']." ON (".$gTables['movmag'].".artico = ".$gTables['artico'].".codice)
			   LEFT JOIN ".$gTables['rigdoc']." ON (".$gTables['movmag'].".id_rif = ".$gTables['rigdoc'].".id_rig)
			   LEFT JOIN ".$gTables['tesdoc']." ON (".$gTables['rigdoc'].".id_tes = ".$gTables['tesdoc'].".id_tes)
			   LEFT JOIN ".$gTables['lotmag']." ON (".$gTables['lotmag'].".id = ".$gTables['movmag'].".id_lotmag)
			   LEFT JOIN ".$gTables['anagra']." ON (".$gTables['anagra'].".id = ".$gTables['clfoco'].".id_anagra)";
        $rs=gaz_dbi_dyn_query ($what,$table,$where, 'datreg ASC, id_mov ASC, clfoco ASC, operat DESC, tipdoc ASC');
        while ($r = gaz_dbi_fetch_array($rs)) {
            $m[] = $r;
        }
        return $m;
    }

// --------------------------------------------------------------------------
// Conversione di un record TXT (49 campi) nella struttura SOAP OperazioneType.
// La mappatura riprende quella già verificata con il test OperSiRO in produzione.
// --------------------------------------------------------------------------
function sianCreateWsNumero($fields, $index, $name)
{
    $value = trim((string)($fields[$index] ?? ''));
    if ($value === '') {
        return null;
    }
    if (!preg_match('/^\d+$/', $value)) {
        throw new Exception('Campo numerico non valido: ' . $name . ' = ' . $value);
    }
    return (int)$value;
}

function sianCreateWsTesto($fields, $index)
{
    $value = trim((string)($fields[$index] ?? ''));
    return $value === '' ? null : $value;
}

function sianCreateWsData($fields, $index, $name)
{
    $value = trim((string)($fields[$index] ?? ''));
    if ($value === '') {
        return null;
    }
    if (!preg_match('/^\d{8}$/', $value)) {
        throw new Exception('Formato data non valido nel campo ' . $name . ': ' . $value);
    }
    $date = DateTime::createFromFormat('!dmY', $value);
    if (!$date || $date->format('dmY') !== $value) {
        throw new Exception('Data non valida nel campo ' . $name . ': ' . $value);
    }
    return $value;
}

function sianCreateWsDataOra($fields, $index, $name)
{
    $value = trim((string)($fields[$index] ?? ''));
    if ($value === '') {
        return null;
    }
    if (strlen($value) > 17) {
        throw new Exception('Data/ora troppo lunga nel campo ' . $name);
    }
    return $value;
}

function sianCreateWsLeggiRecord($filePath, $cuaaConfigurato, $idStabilimentoConfigurato)
{
    if (!is_file($filePath) || !is_readable($filePath)) {
        throw new Exception('File TXT non trovato o non leggibile.');
    }

    $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false || count($lines) < 1) {
        throw new Exception('Il file TXT non contiene movimenti da trasmettere.');
    }

    $operazioni = [];
    $cuaaAtteso = strtoupper(trim((string)$cuaaConfigurato));
    $idStabAtteso = sprintf('%010d', (int)$idStabilimentoConfigurato);

    foreach ($lines as $numeroRiga => $line) {
        $line = rtrim($line, "\r\n");
        $fields = explode(';', $line);

        // Il tracciato SIAN termina con ';': il cinquantesimo elemento deve essere vuoto.
        if (count($fields) === 50 && $fields[49] === '') {
            array_pop($fields);
        }
        if (count($fields) !== 49) {
            throw new Exception('Record ' . ($numeroRiga + 1) . ': attesi 49 campi dati, trovati ' . count($fields) . '.');
        }

        $cuaaRecord = strtoupper(trim($fields[0]));
        if ($cuaaRecord === '' || $cuaaRecord !== $cuaaAtteso) {
            throw new Exception('Record ' . ($numeroRiga + 1) . ': il CUAA del TXT non coincide con quello configurato per il Web Service.');
        }

        $idRecord = sianCreateWsNumero($fields, 1, 'IdStabilimento');
        if ($idRecord === null || sprintf('%010d', $idRecord) !== $idStabAtteso) {
            throw new Exception('Record ' . ($numeroRiga + 1) . ': ID stabilimento non coincidente con quello configurato in GAzie.');
        }

        $tipoRecord = trim($fields[48]);
        if ($tipoRecord !== 'I') {
            throw new Exception('Il file generato contiene un record diverso da un inserimento (I). Invio Web Service interrotto.');
        }

        $op = new stdClass();
        $op->Cuaa = new stdClass();
        if (preg_match('/^\d{11}$/', $cuaaRecord)) {
            $op->Cuaa->CodiceFiscalePersonaGiuridica = $cuaaRecord;
        } else {
            $op->Cuaa->CodiceFiscalePersonaFisica = $cuaaRecord;
        }

        $op->IdStabilimento = $idRecord;
        $op->NumeOper = sianCreateWsNumero($fields, 2, 'NumeOper');
        $op->DataOper = sianCreateWsData($fields, 3, 'DataOper');
        $op->NumeDocuGiust = sianCreateWsTesto($fields, 4);
        $op->DataDocuGiust = sianCreateWsData($fields, 5, 'DataDocuGiust');
        $op->CodiOper = trim($fields[6]);
        $op->CodiSoggFcto = sianCreateWsNumero($fields, 7, 'CodiSoggFcto');
        $op->CodiSoggComm = sianCreateWsNumero($fields, 8, 'CodiSoggComm');
        $op->QntaCariOlve = sianCreateWsNumero($fields, 9, 'QntaCariOlve');
        $op->QntaScarOlve = sianCreateWsNumero($fields, 10, 'QntaScarOlve');
        $op->CodiceSilos = sianCreateWsTesto($fields, 11);
        $op->CodiceSilosDest = sianCreateWsTesto($fields, 12);
        $op->IdStabilimentoDest = sianCreateWsNumero($fields, 13, 'IdStabilimentoDest');
        $op->DescCateOlio = sianCreateWsNumero($fields, 14, 'DescCateOlio');
        $op->DescCateOlioFineOper = sianCreateWsNumero($fields, 15, 'DescCateOlioFineOper');
        $op->DescOrigOlioMacr = sianCreateWsNumero($fields, 16, 'DescOrigOlioMacr');
        $op->DescOrigOlioSpec = sianCreateWsTesto($fields, 17);
        $op->DescOrigOlioMacrFineOper = sianCreateWsNumero($fields, 18, 'DescOrigOlioMacrFineOper');
        $op->DescOrigOlioSpecFineOper = sianCreateWsTesto($fields, 19);
        $op->QntaCariSans = sianCreateWsNumero($fields, 20, 'QntaCariSans');
        $op->QntaScarSans = sianCreateWsNumero($fields, 21, 'QntaScarSans');
        $op->QntaCariOlioSfus = sianCreateWsNumero($fields, 22, 'QntaCariOlioSfus');
        $op->QntaScarOlioSfus = sianCreateWsNumero($fields, 23, 'QntaScarOlioSfus');
        $op->QntaCariOlioConf = sianCreateWsNumero($fields, 24, 'QntaCariOlioConf');
        $op->QntaScarOlioConf = sianCreateWsNumero($fields, 25, 'QntaScarOlioConf');
        $op->QntaPerdLavo = sianCreateWsNumero($fields, 26, 'QntaPerdLavo');
        $op->LottOlio = sianCreateWsTesto($fields, 27);
        $op->DescNote = sianCreateWsTesto($fields, 28);
        $op->FlagLavoContTerz = trim($fields[29]);
        $op->FlagIndiPrimSpre = trim($fields[30]);
        $op->FlagIndiPrimSpreFineOper = trim($fields[31]);
        $op->FlagIndiEstrFred = trim($fields[32]);
        $op->FlagIndiEstrFredFineOper = trim($fields[33]);
        $op->FlagBiol = trim($fields[34]);
        $op->FlagBiolFineOper = trim($fields[35]);
        $op->FlagConv = trim($fields[36]);
        $op->FlagConvFineOper = trim($fields[37]);
        $op->FlagNonEtic = trim($fields[38]);
        $op->FlagNonEticFineOper = trim($fields[39]);
        $op->DataRaccOliv = sianCreateWsDataOra($fields, 40, 'DataRaccOliv');
        $op->DataMoliOliv = sianCreateWsDataOra($fields, 41, 'DataMoliOliv');
        $op->Annata = sianCreateWsNumero($fields, 42, 'Annata');
        $op->SeriCollDal = sianCreateWsTesto($fields, 43);
        $op->SeriCollAl = sianCreateWsTesto($fields, 44);
        $op->CapaConf = sianCreateWsNumero($fields, 45, 'CapaConf');
        $op->DataCert = sianCreateWsData($fields, 46, 'DataCert');
        $op->NumeCert = sianCreateWsTesto($fields, 47);
        $op->TipoRecoInvi = $tipoRecord;

        if (empty($op->NumeOper) || empty($op->DataOper) || $op->CodiOper === '') {
            throw new Exception('Record ' . ($numeroRiga + 1) . ': uno o più campi obbligatori non sono validi.');
        }

        $operazioni[] = $op;
    }

    return $operazioni;
}

function sianCreateWsClient($wsdl, $endpoint, $username, $password)
{
    if (!class_exists('SoapClient')) {
        throw new Exception('Estensione PHP SOAP non attiva.');
    }
    if (!is_file($wsdl) || !is_readable($wsdl)) {
        throw new Exception('WSDL locale icqrfWSOlio.wsdl non trovato o non leggibile.');
    }

    $context = stream_context_create([
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        'http' => ['timeout' => 120]
    ]);
    $client = new SoapClient($wsdl, [
        'location' => $endpoint,
        'exceptions' => true,
        'trace' => false,
        'cache_wsdl' => WSDL_CACHE_NONE,
        'connection_timeout' => 30,
        'soap_version' => SOAP_1_1,
        'stream_context' => $context
    ]);

    $auth = new stdClass();
    $auth->username = $username;
    $auth->password = $password;
    $auth->nomeServizio = 'OperSiRO';
    $header = new SoapHeader(
        'http://cooperazione.sian.it/schema/SoapAutenticazione',
        'SOAPAutenticazione',
        $auth,
        false
    );
    $client->__setSoapHeaders([$header]);
    return $client;
}

$type_array=array();

//**************
// $type_zero è la stringa formattata SIAN vuota *** NON TOCCARE MAI!!! ***
$type_zero="                ;0000000000;0000000000;        ;          ;        ;          ;0000000000;0000000000;0000000000000;0000000000000;          ;          ;0000000000;00;00;00;                                                                                ;00;                                                                                ;0000000000000;0000000000000;0000000000000;0000000000000;0000000000000;0000000000000;0000000000000;                    ;                                                                                                                                                                                                                                                                                                            ; ; ; ; ; ; ; ; ; ; ; ;                 ;                 ;0000;          ;          ;             ;        ;          ; ;";
// $type_zero è la stringa formattata SIAN vuota *** NON TOCCARE MAI!!! ***
//***************

$giori = substr($_GET['ri'],0,2);
$mesri = substr($_GET['ri'],2,2);
$annri = substr($_GET['ri'],4,4);
$utsri= mktime(0,0,0,$mesri,$giori,$annri);
$giorf = substr($_GET['rf'],0,2);
$mesrf = substr($_GET['rf'],2,2);
$annrf = substr($_GET['rf'],4,4);
$utsrf= mktime(0,0,0,$mesrf,$giorf,$annrf);

$giosta = substr($_GET['ds'],0,2);
$messta = substr($_GET['ds'],2,2);
$annsta = substr($_GET['ds'],4,4);

$progr=0;
$datsta=$annsta.$messta.$giosta;
$datrf=$annrf.$mesrf.$giorf;

foreach ($prevfiles as $files){ // se nella stessa giornata sono stati creati altri file SIAN aumento il progressivo
	$f=explode("_",$files);
	if (isset($f[1])){
		if ($f[1]==$datsta){
			if($f[2]>$progr){
				$progr=$f[2];
			}
		}
	}
}
// Considero anche i nomi già registrati nella tabella esiti: un file eliminato
// localmente non deve far riutilizzare un codice_file già presente nell'archivio DB.
$prefissoFileSian = (string)$admin_aziend['codfis'] . '_' . $datsta . '_';
$sqlProgressiviDb = "SELECT codice_file FROM " . $gTables['sian_file_esiti'] . " WHERE codice_file LIKE ?";
$stmtProgressiviDb = mysqli_prepare($link, $sqlProgressiviDb);
if (!$stmtProgressiviDb) {
    die('Errore nella lettura dei progressivi SIAN già archiviati: ' . htmlspecialchars(mysqli_error($link), ENT_QUOTES, 'UTF-8'));
}
$likeProgressiviDb = $prefissoFileSian . '%';
mysqli_stmt_bind_param($stmtProgressiviDb, 's', $likeProgressiviDb);
if (!mysqli_stmt_execute($stmtProgressiviDb)) {
    $erroreProgressiviDb = mysqli_stmt_error($stmtProgressiviDb);
    mysqli_stmt_close($stmtProgressiviDb);
    die('Errore nella lettura dei progressivi SIAN già archiviati: ' . htmlspecialchars($erroreProgressiviDb, ENT_QUOTES, 'UTF-8'));
}
mysqli_stmt_bind_result($stmtProgressiviDb, $nomeStoricoDb);
while (mysqli_stmt_fetch($stmtProgressiviDb)) {
    if (preg_match('/^' . preg_quote((string)$admin_aziend['codfis'], '/') . '_' . preg_quote($datsta, '/') . '_(\d{5})_OPERREGI\.txt$/i', (string)$nomeStoricoDb, $matchProgressivoDb)) {
        $progressivoDb = (int)$matchProgressivoDb[1];
        if ($progressivoDb > $progr) {
            $progr = $progressivoDb;
        }
    }
}
mysqli_stmt_close($stmtProgressiviDb);
$progr++;


if (!isset($_POST['ritorno'])){// Antonio Germani - se non è stata ricaricata la pagina creo il nome del file
	$namefile=$admin_aziend['codfis']."_".$datsta."_".sprintf ("%05d",$progr)."_OPERREGI.txt";
} else { // altrimenti riprendo il nome file già creato
	$namefile=(string)($_POST['namefile'] ?? '');
    $patternNomeFile = '/^' . preg_quote((string)$admin_aziend['codfis'], '/') . '_[0-9]{8}_[0-9]{5}_OPERREGI\.txt$/i';
    if (!preg_match($patternNomeFile, $namefile)) {
        die('Nome file SIAN non valido.');
    }
}
$ritorno="file creato";
$gazTimeFormatter->setPattern('yyyyMMdd');
$result=getMovements($gazTimeFormatter->format(new DateTime('@'.$utsri)),$gazTimeFormatter->format(new DateTime('@'.$utsrf)));

if (sizeof($result) > 0 AND !isset($_POST['ritorno'])) { // se ci sono movimenti e la pagina non è stata ricaricata creo il file
	$myfile = fopen(DATA_DIR."files/".$admin_aziend['codice']."/sian/".$namefile, "w") or die("Unable to open file!");
	$nprog=1;$lastdatdoc="";$nprog_preced_file=0;
	foreach ($result as $key => $row) {
    if ($row['cod_operazione']==3 && intval($row['tesdoc'])>0){// se è un carico di magazzino effettuato in manuale, aggiungo i riferimenti mancanti ma obbligatori
      $table=$gTables['tesdoc']." LEFT JOIN ".$gTables['clfoco']." ON (".$gTables['tesdoc'].".clfoco = ".$gTables['clfoco'].".codice) LEFT JOIN ".$gTables['anagra']." ON (".$gTables['clfoco'].".id_anagra = ".$gTables['anagra'].".id)";
      $what = $gTables['anagra'].".ragso1, ".$gTables['anagra'].".ragso2, ".$gTables['anagra'].".id_SIAN, ".$gTables['tesdoc'].".numdoc, ".$gTables['tesdoc'].".datemi";
      $where=$gTables['tesdoc'].".id_tes = ".intval($row['tesdoc']);
      $rif=gaz_dbi_dyn_query ($what,$table,$where);
      $re=gaz_dbi_fetch_array($rif);
      $row['id_SIAN']=$re['id_SIAN'];
      $row['ragso1']=$re['ragso1'].' '.$re['ragso2'];
      $row['numdoc']=$re['numdoc'];
      $row['datdoc']=$re['datemi'];
    }
		$type_array= explode (";", $type_zero); // azzero il type array per ogni movimento da creare
		$note="";
		if ($row['SIAN']>0) {
			if ( $_GET['ud']==str_replace("-", "", $row['datdoc']) AND strlen ($row['status']) > 1) {
				// escludo i movimenti già inseriti null'ultimo file con stessa data
				$nprog_preced_file++; // segno il progressivo per la stessa data del precedente file
			} else {
					if (intval($row['id_orderman'])>0 AND $row['operat']==-1 AND $row['cod_operazione']<>"S7"){ // se è uno scarico di produzione
						continue; // escludo il movimento dal ciclo di creazione file perché le uscite di produzione di olio vengono lavorate insieme alle entrate
					}
					if ($lastdatdoc==$row['datdoc']){ // se il movimento ha la stessa data del precedente aumento il progressivo
						$nprog++;
					} else {
						if (intval($nprog_preced_file)>0 AND $_GET['ud']==str_replace("-", "", $row['datdoc'])){ // se ho un numero progressivo del file precedente e sono nella stessa data
							$nprog=$nprog_preced_file+1;// proseguo la numerazione del file precedente stessa data
							$nprog_preced_file=0;
						} else { // altrimenti ricomincio da 1
							$nprog=1;
						}
					}
					if (isset($row['datdoc'])) { //se c'è la data documento, imposto la data operazione come GGMMAAA
						$gio = substr($row['datdoc'],8,2);
						$mes = substr($row['datdoc'],5,2);
						$ann = substr($row['datdoc'],0,4);
						$dd=$gio.$mes.$ann;// data operazione
						$datdoc=$gio.$mes.$ann;// data documento nel formato GGMMAAA
					} else { // altrimenti la data operazione è quella di registrazione movimento
						$gio = substr($row['datreg'],8,2);
						$mes = substr($row['datreg'],5,2);
						$ann = substr($row['datreg'],0,4);
						$dd=$gio.$mes.$ann;
					}
		// >> Antonio Germani - caso produzione da orderman

					if (intval($row['id_orderman'])>0 AND $row['operat']==1){ // se è una produzione e il movimento è di entrata
						// cerco il movimento/i di scarico connesso/i
						unset($rs);
						$rs=gaz_dbi_dyn_query ("*",$gTables['camp_mov_sian'],"id_mov_sian_rif = '".$row['id_mov_sian']."'");
						$row4['quanti']=0;
						$row5=gaz_dbi_get_row($gTables['camp_artico'], 'codice', $row['artico']);
						foreach ($rs as $mov_sian){
							$rowmag=gaz_dbi_get_row($gTables['movmag'], 'id_mov', $mov_sian['id_movmag']);
							$row4['quanti']=$row4['quanti']+$rowmag['quanti'];
							$row['varieta']=$mov_sian['varieta'];
						}
						$row4['quanti'] = sprintf ("%013d", str_replace(".", "", number_format ($row4['quanti'],3))); // tolgo il separatore decimali perché il SIAN non lo vuole. le ultime tre cifre sono sempre decimali. Aggiungo zeri iniziali.
						$quantilitri=number_format($row['quanti']*$row5['confezione'],3);// trasformo le confezioni in litri
						$quantilitri = str_replace(".", "", $quantilitri); // tolgo il separatore decimali perché il SIAN non lo vuole. le ultime tre cifre sono sempre decimali. Aggiungo zeri iniziali.

						if ($row5['estrazione']==1){
							$type_array[31]="X"; // Flag prima spremitura a freddo a fine operazione
							$type_array[30]="X"; // Flag prima spremitura a freddo
						}
						if ($row5['estrazione']==2){
							$type_array[33]="X"; // Flag estratto a freddo a fine operazione
							$type_array[32]="X"; // Flag estratto a freddo
						}
						if ($row5['biologico']==1){ // se è biologico a fine operazione deve esserlo anche prima
							$type_array[35]="X"; // Flag biologico a fine operazione
							$type_array[34]="X"; // Flag biologico
						}
						if ($row5['biologico']==2){ // se è in conversione a fine operazione deve esserlo anche prima
							$type_array[37]="X"; // Flag in conversione a fine operazione
							$type_array[36]="X"; // Flag in conversione
						}
						$datdoc=""; // i tipi operazione L non vogliono la data del documento giustificativo
						$row['confezione']=""; // il campo capacità confezione, pur essendo previsto fra i campi facoltativi, viene rifiutato nei tipi operazione L
						if ($row['cod_operazione'] === 'O0') {// Codice operazione SIAN: classificazione							
							$type_array[6] = str_pad("O0", 10);
							// Categoria iniziale: olio in attesa di classificazione
							$row['categoria'] = 3;
							// Categoria finale: quella dell'articolo prodotto
							$type_array[15] = sprintf("%02d", $row5['categoria']);
							// Quantità di olio sfuso caricata
							$type_array[22] = sprintf(
								"%013d",
								str_replace(".", "", number_format($row['quanti'], 3))
							);
							// Quantità totale di olio sfuso scaricata dai componenti
							$type_array[23] = $row4['quanti'];
							// O0 non prevede documento giustificativo
							$row['numdoc'] = "";
							$datdoc = "";
							if (strlen($row['varieta'])>3){
								$type_array[28]=str_pad(substr(("Varietà ".$row['varieta']), 0, 300 ), 300); // Note (varietà)
							}
						}
						if ($row['cod_operazione']==1){// Confezionamento con etichettatura
							$row['numdoc']="";
							$type_array[6]=str_pad("L", 10); // codice operazione
							$type_array[23]=sprintf ("%013d",$row4['quanti']); // quantità scarico olio sfuso
							$type_array[24]=sprintf ("%013d",$quantilitri); // quantità carico olio confezionato in litri
							$type_array[18]=sprintf ("%02d",$row5['or_macro']); // Codice Origine olio per macro area a fine operazione
							$type_array[19]=str_pad($row5['or_spec'], 80); // Descrizione Origine olio specifica a fine operazione
							$type_array[27]=str_pad(substr($row['identifier'], 0, 20 ), 20); // Lotto di appartenenza
							$type_array[16]=sprintf ("%02d",$row['or_macro']); // Codice Origine olio per macro area
							if (strlen($row['varieta'])>3){
								$type_array[28]=str_pad(substr(("Varietà ".$row['varieta']), 0, 300 ), 300); // Note (varietà)
							}
						}
						if ($row['cod_operazione']==2){// Confezionamento senza etichettatura
							$row['numdoc']="";
							$type_array[6]=str_pad("L1", 10); // codice operazione
							$type_array[23]=sprintf ("%013d",$row4['quanti']); // quantità scarico olio sfuso
							$type_array[24]=sprintf ("%013d",$quantilitri); // quantità carico olio confezionato in litri
							$type_array[18]=sprintf ("%02d",$row5['or_macro']); // Codice Origine olio per macro area a fine operazione
							$type_array[19]=str_pad($row5['or_spec'], 80); // Descrizione Origine olio specifica a fine operazione
							$type_array[39]="X"; // Flag NON etichettato a fine operazione
							$type_array[27]=str_pad(substr($row['identifier'], 0, 20 ), 20); // Lotto di appartenenza
							$type_array[16]=sprintf ("%02d",$row['or_macro']); // Codice Origine olio per macro area
							if (strlen($row['varieta'])>3){
								$type_array[28]=str_pad(substr(("Varietà ".$row['varieta']), 0, 300 ), 300); // Note (varietà)
							}
						}
						if ($row['cod_operazione']==3){// Etichettatura
							$row['numdoc']="";
							$type_array[6]=str_pad("L2", 10); // codice operazione
							$type_array[38]="X"; // Flag NON etichettato
							$type_array[15]=sprintf ("%02d",$row5['categoria']);// categoria olio fine operazione
							$type_array[24]=sprintf ("%013d",$quantilitri); // quantità carico olio confezionato in litri
							$type_array[25]=sprintf ("%013d",$quantilitri); // quantità scarico olio confezionato in litri
							$type_array[18]=sprintf ("%02d",$row5['or_macro']); // Codice Origine olio per macro area a fine operazione
							$type_array[16]=sprintf ("%02d",$row['or_macro']); // Codice Origine olio per macro area
							$type_array[27]=str_pad(substr($row['identifier'], 0, 20 ), 20); // Lotto di appartenenza
							if (strlen($row['varieta'])>3){
								$type_array[28]=str_pad(substr(("Varietà ".$row['varieta']), 0, 300 ), 300); // Note (varietà)
							}
						}
						if ($row['cod_operazione']==4){// Svuotamento di olio confezionato
							$type_array[6]=str_pad("X", 10); // codice operazione
							$type_array[18]=sprintf ("%02d",$row5['or_macro']); // Codice Origine olio per macro area a fine operazione
							$type_array[19]=str_pad($row5['or_spec'], 80); // Descrizione Origine olio specifica a fine operazione
							$type_array[15]=sprintf ("%02d",$row5['categoria']);// categoria olio fine operazione
							if ($row['etichetta']==0){// Flag NON etichettato
								$type_array[38]="X";
							}
							if (strlen($row['varieta'])>3){
								$type_array[28]=str_pad(substr(("Varietà ".$row['varieta']), 0, 300 ), 300); // Note (varietà)
							}
						}
						if ($row['cod_operazione']==5){// Movimentazione interna senza cambio di origine
							$type_array[6]=str_pad("M1", 10); // codice operazione
							$type_array[18]=sprintf ("%02d",$row5['or_macro']); // Codice Origine olio per macro area a fine operazione
							$type_array[19]=str_pad($row5['or_spec'], 80); // Descrizione Origine olio specifica a fine operazione
							$type_array[15]=sprintf ("%02d",$row5['categoria']);// categoria olio fine operazione
							$type_array[23]=sprintf ("%013d",str_replace(".", "", number_format($row['quanti'],3))); // quantità scarico olio sfuso
							$type_array[22]=sprintf ("%013d",str_replace(".", "", number_format($row['quanti'],3))); // quantità scarico olio sfuso
							$change=$row['recip_stocc']; // devo scambiare i contenitori
							$row['recip_stocc']=$row['recip_stocc_destin'];
							$row['recip_stocc_destin']=$change;
							if (strlen($row['varieta'])>3){
								$type_array[28]=str_pad(substr($row['varieta'], 0, 300 ), 300); // Note (varietà)
							}
							$row['numdoc']="";// azzero numero documento giustificativo perché non ammesso con M1
						}
					}
					if (intval($row['id_orderman'])>0 AND $row['operat']==-1 AND $row['cod_operazione']=="S7") {// è un'uscita di olio per produrre altro
						$type_array[6]=str_pad("S7", 10); // codice operazione > S7 scarico di olio destinato ad altri usi
						if ($row['SIAN']==1){ // se è olio
							if ($row['confezione']==0) { // se è sfuso
								$type_array[23]=sprintf ("%013d", str_replace(".", "", number_format($row['quanti'],3)));
							} else { // se è confezionato
								$row['recip_stocc']="";
								$quantilitri=number_format($row['quanti']*$row['confezione'],3);// trasformo le confezioni in litri
								$quantilitri = str_replace(".", "", $quantilitri);
								$type_array[25]=sprintf ("%013d",$quantilitri);
								$type_array[27]=str_pad(substr($row['identifier'], 0, 20 ), 20); // Lotto di appartenenza
								if ($row['etichetta']==0){// Flag NON etichettato
									$type_array[38]="X";
								}
							}
							$type_array[28]=str_pad($row['desdoc'], 300); // note, obbligatorio con S7
						} else { //se sono olive
							$type_array[10]=sprintf ("%013d", str_replace(".", "", number_format($row['quanti'],3)));
						}
						$row['confezione']=""; // annullo capacità confezione perché con S7 non è ammessa
						$datdoc=""; // annullo data documento giustificativo perché con S7 non è ammessa
					}

		// >> Antonio Germani - Caso Carico da acquisti e magazzino

					if ($row['operat']==1 AND intval($row['id_orderman'])==0){ //se è un carico NON connesso a produzione
						if ($row['cod_operazione']==10){// carico olio lampante da recupero
							$type_array[22]=sprintf ("%013d", str_replace(".", "", number_format($row['quanti'],3))); // carico olio sfuso
							$row['categoria']="4"; // categoria olio lampante
							$row['or_spec']="";
							$row['or_macro']="";
							$row['estrazione']="";
							$row['biologico']="";
							$row['numdoc']="";
							$datdoc="";
						} else {
							if ($row['SIAN']==1){ // se è olio
								if ($row['confezione']==0) { // se è sfuso

									$type_array[22]=sprintf ("%013d", str_replace(".", "", number_format($row['quanti'],3)));

								} else { // se è confezionato
									$quantilitri=number_format($row['quanti']*$row['confezione'],3);// trasformo le confezioni in litri
									$quantilitri = str_replace(".", "", $quantilitri);
									$type_array[24]=sprintf ("%013d",$quantilitri);
									$type_array[27]=str_pad(substr($row['identifier'], 0, 20 ), 20); // Lotto di appartenenza
									if ($row['etichetta']==0){// Flag NON etichettato
										$type_array[38]="X";
									}
								}
							} else { //se sono olive
								$type_array[9]=sprintf ("%013d", str_replace(".", "", number_format($row['quanti'],3)));
							}
							if ($row['cod_operazione']==3 OR $row['cod_operazione']==8 ){
								$type_array[7]=sprintf ("%010d",$row['id_SIAN']); // identificatore fornitore/cliente/terzista
							}
							$type_array[7]=sprintf ("%010d",$row['id_SIAN']); // identificatore fornitore/cliente/terzista/committente
							$row['confezione']="";
							if ($row['cod_operazione']==5 OR $row['cod_operazione']==9 OR $row['cod_operazione']==10) {
								$type_array[7]=sprintf ("%010d",""); // identificatore fornitore/cliente/terzista/committente
							}
							if ($row['cod_operazione']==5) {
								$type_array[13]=sprintf ("%010d",$row['id_SIAN']); // identificativo stabilimento di provenienza/destinazione olio
							}
						}
						$type_array[6]=str_pad("C".$row['cod_operazione'], 10); // codice operazione						
						if (strlen($row['varieta'])>3){
							$type_array[28]=str_pad(substr(("Varietà ".$row['varieta']), 0, 300 ), 300); // Note (varietà)
						}
						if (intval($row['cod_operazione'])==8 && intval($row['id_SIAN'])==0){// se è un reso di olio confezionato da clienti privati(senza codice SIAN)
							$type_array[6]=str_pad("Z", 10); // codice operazione generica
							if (strlen($row['varieta'])>3){
								$type_array[28]=str_pad(substr(("Reso olio confezionato da cliente privato - Varietà ".$row['varieta']), 0, 300 ), 300); // Note (reso da privato e varietà)
							}else{
								$type_array[28]=str_pad(substr(("Reso olio confezionato da cliente privato"), 0, 300 ), 300); // Note (reso da privato)

							}
						}
					}

		// >> Antonio Germani - Caso Scarico da vendite, magazzino e da DDL (ddt acquisto in conto la vorazione)

					if ($row['operat']==-1 AND intval($row['id_orderman'])==0){ // se è uno scarico NON connesso a produzione
						if ($row['tipdoc'] == "DDL" && $row['cod_operazione']="P"){
							$note="Campionamento/analisi ";
              $row['numdoc']="";
							$datdoc="";
							$type_array[28]=str_pad(substr($note, 0, 300 ), 300); // Note (campionamento o analisi)
						}
						$type_array[6]=str_pad("S".$row['cod_operazione'], 10); // codice operazione
						if ($row['SIAN']==1){ // se è olio
							if ($row['confezione']==0) { // se è sfuso
								$type_array[23]=sprintf ("%013d", str_replace(".", "", number_format($row['quanti'],3)));
							} else { // se è confezionato
								$quantilitri=number_format($row['quanti']*$row['confezione'],3);// trasformo le confezioni in litri
								$quantilitri = str_replace(".", "", $quantilitri);
								$type_array[25]=sprintf ("%013d",$quantilitri);
								$type_array[27]=str_pad(substr($row['identifier'], 0, 20 ), 20); // Lotto di appartenenza
							}
						} else { //se sono olive
							$type_array[10]=sprintf ("%013d", str_replace(".", "", number_format($row['quanti'],3)));
						}

						$row['confezione']="";// Tutte le operazioni di Vendita non vogliono la confezione indicata

						if ($row['cod_operazione']==1 OR $row['cod_operazione']==2 OR $row['cod_operazione']==3 OR $row['cod_operazione']==5 OR $row['cod_operazione']==10){
							$type_array[7]=sprintf ("%010d",$row['id_SIAN']); // identificatore fornitore/cliente/terzista/
							if (strlen($row['varieta'])>3){
								$type_array[28]=str_pad(substr(($note."Varietà ".$row['varieta']), 0, 300 ), 300); // Note (varietà)
							}
						}
						if ($row['cod_operazione']==6) { // cessione omaggio
							$type_array[7]=sprintf ("%010d",$row['id_SIAN']); // identificatore fornitore/cliente/terzista//facoltativo
							if (strlen($row['varieta'])>3){
								$type_array[28]=str_pad(substr(($note."Varietà ".$row['varieta']), 0, 300 ), 300); // Note (varietà)
							}
						}
						if ($row['cod_operazione']==4) {// scarico trasferimento ad altro deposito stessa impresa
							$type_array[13]=sprintf ("%010d",$row['id_SIAN']); // identificativo stabilimento di provenienza/destinazione olio
							if (strlen($row['varieta'])>3){
								$type_array[28]=str_pad(substr(($note."Varietà ".$row['varieta']), 0, 300 ), 300); // Note (varietà)
							}
						}
						if ($row['cod_operazione']==7) { // scarico altri usi
							$row['numdoc']="";
							$datdoc="";
							$row['confezione']="";
							$type_array[28]=str_pad("altro uso generico", 300); // note, obbligatorie con S7
						}
						if ($row['cod_operazione']==8) { //scarico autoconsumo
							$row['numdoc']="";
							$datdoc="";
							$row['confezione']="";
						}
						if ($row['cod_operazione']==12) { // Perdite o cali di olio
							$row['numdoc']="";
							$datdoc="";
							$row['confezione']="";
							$type_array[6]=str_pad("SP", 10); // codice operazione
						}
						if ($row['cod_operazione']==13) { // Separazione Morchie
							$row['numdoc']="";
							$datdoc="";
							$row['confezione']="";
							$type_array[6]=str_pad("Q", 10); // codice operazione
						}
					}

		// Antonio Germani - campi comuni a tutti i casi

					$type_array[0]=str_pad($admin_aziend['codfis'], 16); // aggiunge spazi finali
					$type_array[1]=sprintf ("%010d",$id_sian['val']); // identificativo stabilimento/deposito
					$type_array[2]=sprintf ("%010d",$nprog); // num. progressivo
					$type_array[3]=str_pad($dd, 8);//data dell'operazione
					$type_array[4]=str_pad($row['numdoc'], 10);// numero documento giustificativo
					$type_array[5]=str_pad($datdoc, 8);//data del documento giustificativo
					$type_array[11]=str_pad(substr($row['recip_stocc'], 0, 10 ), 10); // identificativo recipiente o silos di stoccaggio
					$type_array[12]=str_pad(substr($row['recip_stocc_destin'], 0, 10 ), 10); // identificativo recipiente o silos di stoccaggio destinazione
					$type_array[14]=sprintf ("%02d",$row['categoria']); // Categoria olio
					$type_array[16]=sprintf ("%02d",$row['or_macro']); // Codice Origine olio per macro area
					$type_array[17]=str_pad($row['or_spec'], 80); // Descrizione Origine olio specifica

					if ($row['estrazione']==1){
						$type_array[30]="X"; // Flag prima spremitura a freddo
					}
					if ($row['estrazione']==2){
						$type_array[32]="X"; // Flag estratto a freddo
					}
					if ($row['biologico']==1){
						$type_array[34]="X"; // Flag biologico
					}
					if ($row['biologico']==2){
						$type_array[36]="X"; // Flag in conversione
					}

					if ($row['confezione']>0){
						$type_array[45]=sprintf ("%013d", str_replace(".", "", $row['confezione'])); // capacità confezione
					}
					$type_array[48]="I";
					$type= implode(";",$type_array);
					$type=$type."\r\n";// il SIAN richiede un ritorno a capo dopo ogni record
					fwrite($myfile, $type);
					$lastdatdoc=$row['datdoc'];
					// modifico lo status del movimento SIAN come inviato inserendoci il nome file
					gaz_dbi_put_row($gTables['camp_mov_sian'], 'id_mov_sian', $row['id_mov_sian'], 'status', $namefile);
			}
		}
	}
	fclose($myfile);
	

    // ==========================================================
    // NORMALIZZAZIONE FILE SIAN
    // Raggruppamento per data e progressivo univoco
    // ==========================================================

    $sianDirNorm = DATA_DIR . "files/" . $admin_aziend['codice'] . "/sian/";
    $sianPathNorm = $sianDirNorm . $namefile;

    // Leggo il file appena generato
    $righeNuovoFile = @file(
        $sianPathNorm,
        FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES
    );

    if ($righeNuovoFile === false) {
        die("Errore: impossibile rileggere il file SIAN generato.");
    }

    $cuaaNorm = strtoupper(trim($admin_aziend['codfis']));
    $idStabNorm = sprintf("%010d", $id_sian['val']);

    // Identifico i file storici di questa azienda
    $patternStorico = '/^' . preg_quote($cuaaNorm, '/') .
                      '_[0-9]{8}_[0-9]{5}_OPERREGI\.txt$/i';

    // Progressivo massimo già utilizzato per ogni data
    $maxStoricoPerData = array();

    $elencoStorico = @scandir($sianDirNorm);

    if ($elencoStorico === false) {
        die("Errore: impossibile leggere la cartella dei file SIAN.");
    }

    // Leggo tutti i precedenti file, inclusi quelli di cancellazione
    foreach ($elencoStorico as $fileStorico) {

        // Escludo il file appena generato
        if (
            $fileStorico == "." ||
            $fileStorico == ".." ||
            $fileStorico == $namefile ||
            !preg_match($patternStorico, $fileStorico)
        ) {
            continue;
        }

        $righeStoriche = @file(
            $sianDirNorm . $fileStorico,
            FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES
        );

        if ($righeStoriche === false) {
            die("Errore nella lettura del file storico: " . $fileStorico);
        }

        foreach ($righeStoriche as $rigaStorica) {

            $campiStorici = explode(";", rtrim($rigaStorica, "\r\n"));

            // Ogni record deve avere 49 campi e il separatore finale
            if (
                count($campiStorici) != 50 ||
                trim($campiStorici[49]) !== ''
            ) {
                die("Formato non valido nel file storico: " . $fileStorico);
            }

            // Considero soltanto la stessa azienda e lo stesso stabilimento
            if (
                strtoupper(trim($campiStorici[0])) !== $cuaaNorm ||
                trim($campiStorici[1]) !== $idStabNorm
            ) {
                continue;
            }

            $dataStorica = trim($campiStorici[3]);
            $numeroStorico = trim($campiStorici[2]);
            $tipoStorico = trim($campiStorici[48]);

            if (
                preg_match('/^[0-9]{8}$/', $dataStorica) !== 1 ||
                preg_match('/^[0-9]+$/', $numeroStorico) !== 1 ||
                ($tipoStorico !== 'I' && $tipoStorico !== 'C')
            ) {
                die("Record non valido nel file storico: " . $fileStorico);
            }

            $numeroStorico = (int)$numeroStorico;

            // Tengo il massimo progressivo della data
            if (
                !isset($maxStoricoPerData[$dataStorica]) ||
                $numeroStorico > $maxStoricoPerData[$dataStorica]
            ) {
                $maxStoricoPerData[$dataStorica] = $numeroStorico;
            }
        }
    }

    // ==========================================================
    // RAGGRUPPAMENTO DEI NUOVI MOVIMENTI PER DATA
    // ==========================================================

    $gruppi = array();

    foreach ($righeNuovoFile as $rigaNuova) {

        $campiNuovi = explode(";", rtrim($rigaNuova, "\r\n"));

        if (
            count($campiNuovi) != 50 ||
            trim($campiNuovi[49]) !== ''
        ) {
            die("Formato non valido nel nuovo file SIAN.");
        }

        $dataNuova = trim($campiNuovi[3]);
        $tipoNuovo = trim($campiNuovi[48]);

        // Il normalizzatore deve lavorare soltanto su inserimenti
        if (
            preg_match('/^[0-9]{8}$/', $dataNuova) !== 1 ||
            $tipoNuovo !== 'I'
        ) {
            die("Normalizzazione interrotta: trovato un record non valido o di cancellazione.");
        }

        // Chiave prefissata per evitare conversioni automatiche PHP
        $chiave = 'D' . $dataNuova;

        if (!isset($gruppi[$chiave])) {
            $gruppi[$chiave] = array(
                'data' => $dataNuova,
                'righe' => array()
            );
        }

        // Mantengo l'ordine originario dei movimenti della stessa data
        $gruppi[$chiave]['righe'][] = $campiNuovi;
    }
	
	// Ordino i gruppi per data crescente (dal più vecchio al più recente)
	// La data DDMMYYYY viene trasformata in YYYYMMDD per il confronto

	uasort($gruppi, function ($a, $b) {

		$dataA = substr($a['data'], 4, 4) .
				 substr($a['data'], 2, 2) .
				 substr($a['data'], 0, 2);

		$dataB = substr($b['data'], 4, 4) .
				 substr($b['data'], 2, 2) .
				 substr($b['data'], 0, 2);

		return strcmp($dataA, $dataB);
	});

    // ==========================================================
    // RINUMERAZIONE E RICOSTRUZIONE DEL FILE
    // ==========================================================

    $contenutoNormalizzato = "";

    foreach ($gruppi as $gruppo) {

        $data = $gruppo['data'];

        // Parto dal massimo progressivo già utilizzato
        // Se non esiste uno storico, parto da zero
        $nprogNormalizzato = isset($maxStoricoPerData[$data])
            ? $maxStoricoPerData[$data]
            : 0;

        foreach ($gruppo['righe'] as $campi) {

            $nprogNormalizzato++;

            // Campo 3: numero operazione SIAN
            $campi[2] = sprintf("%010d", $nprogNormalizzato);

            // Ricostruisco il record mantenendo tutti i campi originali
            $contenutoNormalizzato .= implode(";", $campi) . "\r\n";
        }
    }

    // Riscrivo il file definitivo
    $byteScritti = @file_put_contents(
        $sianPathNorm,
        $contenutoNormalizzato,
        LOCK_EX
    );

    if (
        $byteScritti === false ||
        $byteScritti !== strlen($contenutoNormalizzato)
    ) {
        die("Errore: impossibile salvare il file SIAN normalizzato.");
    }

    // ==========================================================
    // FINE NORMALIZZAZIONE
    // ==========================================================

	
	?>
	<!-- E necessario evitare che se si ricarica la pagina si rigeneri un nuovo file  -->
	<form name="myform" method="POST" enctype="multipart/form-data">
	<input type="hidden" value="<?php echo $ritorno; ?>" name="ritorno">
	<input type="hidden" value="<?php echo $namefile; ?>" name="namefile">
	<script type="text/javascript">
	document.myform.submit();
	</script>
	</form>
	<?php
}

// --------------------------------------------------------------------------
// Trasmissione Web Service del TXT appena generato.
// La scelta WS viene registrata PRIMA della chiamata SOAP: un timeout non
// autorizza un secondo invio, ma soltanto la consultazione successiva.
// --------------------------------------------------------------------------
$sianWsMessaggio = '';
$sianWsErrore = '';
$sianWsIdRichiesta = '';
$sianWsNumeroRecord = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['sian_azione'] ?? '') === 'invia_ws') {
    $transazioneWs = false;
    try {
        $csrfRicevuto = (string)($_POST['csrf'] ?? '');
        if ($csrfRicevuto === '' || !hash_equals($sianChannelCsrf, $csrfRicevuto)) {
            throw new Exception('Richiesta scaduta o non valida. Ricaricare la schermata di generazione.');
        }
        if (empty($_POST['ritorno']) || $_POST['ritorno'] !== 'file creato') {
            throw new Exception('Richiesta di trasmissione non valida.');
        }
        if (trim($ws_sian_username) === '' || trim($ws_sian_password) === '' || trim($ws_sian_cuaa) === '') {
            throw new Exception('Web Service SIAN non configurato: verificare username, password e CUAA in configurazione azienda.');
        }
        if (strtoupper(trim($ws_sian_cuaa)) !== strtoupper(trim($admin_aziend['codfis']))) {
            throw new Exception('Il CUAA configurato per il Web Service non coincide con il codice fiscale dell’azienda GAzie.');
        }
        if (!isset($id_sian['val']) || trim((string)$id_sian['val']) === '' || (int)$id_sian['val'] <= 0) {
            throw new Exception('ID stabilimento SIAN non configurato.');
        }

        $cartellaSianWs = DATA_DIR . 'files/' . $admin_aziend['codice'] . '/sian/';
        $percorsoTxtWs = $cartellaSianWs . $namefile;
        if (!is_file($percorsoTxtWs) || !is_readable($percorsoTxtWs)) {
            throw new Exception('Il TXT appena generato non è disponibile o non è leggibile.');
        }

        // Tutti i record vengono validati e convertiti prima di impegnare il canale WS.
        $operazioniWs = sianCreateWsLeggiRecord($percorsoTxtWs, $ws_sian_cuaa, $id_sian['val']);
        $sianWsNumeroRecord = count($operazioniWs);
        if ($sianWsNumeroRecord < 1) {
            throw new Exception('Il TXT non contiene operazioni da trasmettere.');
        }

        $endpointProduzione = 'https://cooperazione.sian.it/wsTOAST/services/icqrfWSOlio';
        $fileWsdlProduzione = __DIR__ . '/icqrfWSOlio.wsdl';
        $clientWs = sianCreateWsClient(
            $fileWsdlProduzione,
            $endpointProduzione,
            $ws_sian_username,
            $ws_sian_password
        );

        $idRichiestaWs = strtoupper(trim($ws_sian_cuaa)) . '_GAZIE_WS_' . date('YmdHis') . '_' . strtoupper(bin2hex(random_bytes(3)));
        $dataInvioWs = date('Y-m-d H:i:s');
        $tabellaEsiti = $gTables['sian_file_esiti'];
        $transazioneWs = false;

        // Prenoto in modo atomico il canale e l'ID: nessun secondo clic può reinviare il file.
        if (!mysqli_begin_transaction($link)) {
            throw new Exception('Impossibile avviare la transazione per registrare il canale Web Service.');
        }
        $transazioneWs = true;

        $sqlLeggiCanale = "SELECT canale_invio, id_richiesta FROM {$tabellaEsiti} WHERE codice_file = ? FOR UPDATE";
        $stmtLeggiCanale = mysqli_prepare($link, $sqlLeggiCanale);
        if (!$stmtLeggiCanale) {
            throw new Exception('Errore preparazione controllo canale: ' . mysqli_error($link));
        }
        mysqli_stmt_bind_param($stmtLeggiCanale, 's', $namefile);
        if (!mysqli_stmt_execute($stmtLeggiCanale)) {
            $erroreSql = mysqli_stmt_error($stmtLeggiCanale);
            mysqli_stmt_close($stmtLeggiCanale);
            throw new Exception('Errore controllo canale: ' . $erroreSql);
        }
        mysqli_stmt_bind_result($stmtLeggiCanale, $canaleGiaScelto, $idGiaRichiesta);
        $recordCanalePresente = mysqli_stmt_fetch($stmtLeggiCanale);
        mysqli_stmt_close($stmtLeggiCanale);

        if ($recordCanalePresente) {
            if ($canaleGiaScelto === 'TXT') {
                throw new Exception('Per questo file è già stato scelto il canale TXT. L’invio Web Service non è consentito.');
            }
            if ($canaleGiaScelto === 'WS') {
                throw new Exception('Per questo file è già stato scelto il canale Web Service. Non effettuare un nuovo invio. ID richiesta già assegnato: ' . (string)$idGiaRichiesta);
            }
            if ($canaleGiaScelto !== null && $canaleGiaScelto !== '') {
                throw new Exception('Il file ha un canale di trasmissione non riconosciuto: ' . (string)$canaleGiaScelto);
            }

            $sqlPrenota = "UPDATE {$tabellaEsiti}
                           SET canale_invio = 'WS', data_scelta_canale = ?, id_richiesta = ?, data_invio = ?,
                               stato_sian = 'INVIO IN CORSO', esiti_json = NULL, data_interrogazione = NULL,
                               elaborato = 0, ultimo_errore = NULL, risposta_invio_json = NULL
                           WHERE codice_file = ? AND (canale_invio IS NULL OR canale_invio = '')";
            $stmtPrenota = mysqli_prepare($link, $sqlPrenota);
            if (!$stmtPrenota) {
                throw new Exception('Errore preparazione prenotazione Web Service: ' . mysqli_error($link));
            }
            mysqli_stmt_bind_param($stmtPrenota, 'ssss', $dataInvioWs, $idRichiestaWs, $dataInvioWs, $namefile);
        } else {
            $sqlPrenota = "INSERT INTO {$tabellaEsiti}
                           (codice_file, canale_invio, data_scelta_canale, id_richiesta, data_invio,
                            stato_sian, esiti_json, data_interrogazione, elaborato, ultimo_errore, risposta_invio_json)
                           VALUES (?, 'WS', ?, ?, ?, 'INVIO IN CORSO', NULL, NULL, 0, NULL, NULL)";
            $stmtPrenota = mysqli_prepare($link, $sqlPrenota);
            if (!$stmtPrenota) {
                throw new Exception('Errore preparazione registrazione Web Service: ' . mysqli_error($link));
            }
            mysqli_stmt_bind_param($stmtPrenota, 'ssss', $namefile, $dataInvioWs, $idRichiestaWs, $dataInvioWs);
        }

        if (!mysqli_stmt_execute($stmtPrenota)) {
            $erroreSql = mysqli_stmt_error($stmtPrenota);
            mysqli_stmt_close($stmtPrenota);
            throw new Exception('Impossibile registrare il canale Web Service: ' . $erroreSql);
        }
        if ($recordCanalePresente && mysqli_stmt_affected_rows($stmtPrenota) !== 1) {
            mysqli_stmt_close($stmtPrenota);
            throw new Exception('Il canale del file è stato scelto contemporaneamente da un’altra richiesta. Nessun invio effettuato.');
        }
        mysqli_stmt_close($stmtPrenota);

        if (!mysqli_commit($link)) {
            throw new Exception('Impossibile confermare la registrazione del canale Web Service. Nessun invio avviato.');
        }
        $transazioneWs = false;

        // Da questo momento il canale WS e l'ID sono persistenti: in caso di timeout non si reinvia.
        $sianWsIdRichiesta = $idRichiestaWs;
        $inputWs = new stdClass();
        $inputWs->idRichiesta = $idRichiestaWs;
        $inputWs->RichiestaOperazioniInput = new stdClass();
        $inputWs->RichiestaOperazioniInput->OperazioneDettaglioInput = $operazioniWs;

        try {
            $rispostaWs = $clientWs->__soapCall('OperSiRO', [$inputWs]);
            $rispostaWsJson = json_encode($rispostaWs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($rispostaWsJson === false) {
                $rispostaWsJson = json_encode(['errore_serializzazione' => json_last_error_msg()]);
            }
            $esitoImmediato = trim((string)($rispostaWs->Esito ?? ''));
            $messaggioImmediato = trim((string)($rispostaWs->Message ?? ''));
            $statoIniziale = ($esitoImmediato === '04') ? 'DA ELABORARE' : 'INVIO DA VERIFICARE';
            $erroreImmediato = ($esitoImmediato === '04') ? null : ('Risposta OperSiRO: Esito ' . $esitoImmediato . ' - ' . $messaggioImmediato);

            $sqlAggiornaRisposta = "UPDATE {$tabellaEsiti}
                                    SET stato_sian = ?, risposta_invio_json = ?, ultimo_errore = ?, elaborato = 0
                                    WHERE codice_file = ? AND canale_invio = 'WS' AND id_richiesta = ?";
            $stmtAggiornaRisposta = mysqli_prepare($link, $sqlAggiornaRisposta);
            if (!$stmtAggiornaRisposta) {
                throw new Exception('Richiesta trasmessa, ma impossibile preparare il salvataggio della risposta: ' . mysqli_error($link));
            }
            mysqli_stmt_bind_param($stmtAggiornaRisposta, 'sssss', $statoIniziale, $rispostaWsJson, $erroreImmediato, $namefile, $idRichiestaWs);
            if (!mysqli_stmt_execute($stmtAggiornaRisposta)) {
                $erroreSql = mysqli_stmt_error($stmtAggiornaRisposta);
                mysqli_stmt_close($stmtAggiornaRisposta);
                throw new Exception('Richiesta trasmessa, ma impossibile salvare la risposta immediata: ' . $erroreSql);
            }
            mysqli_stmt_close($stmtAggiornaRisposta);

            $sianWsMessaggio = 'Richiesta OperSiRO trasmessa: ' . $sianWsNumeroRecord . ' movimenti. Esito immediato: ' . $esitoImmediato . ($messaggioImmediato !== '' ? ' - ' . $messaggioImmediato : '') . '. La verifica definitiva sarà eseguita alla prossima apertura della pagina admin_sian_files.php.';
        } catch (Throwable $eInvio) {
            $erroreInvio = $eInvio->getMessage();
            $sqlErroreInvio = "UPDATE {$tabellaEsiti}
                               SET stato_sian = 'INVIO DA VERIFICARE', ultimo_errore = ?, elaborato = 0
                               WHERE codice_file = ? AND canale_invio = 'WS' AND id_richiesta = ?";
            $stmtErroreInvio = mysqli_prepare($link, $sqlErroreInvio);
            if ($stmtErroreInvio) {
                mysqli_stmt_bind_param($stmtErroreInvio, 'sss', $erroreInvio, $namefile, $idRichiestaWs);
                mysqli_stmt_execute($stmtErroreInvio);
                mysqli_stmt_close($stmtErroreInvio);
            }
            error_log('SIAN OperSiRO invio (' . $namefile . ', ' . $idRichiestaWs . '): ' . $erroreInvio);
            $sianWsErrore = 'La chiamata OperSiRO non ha restituito una risposta certa. Il tentativo e l’ID richiesta sono stati conservati: NON ripetere l’invio. Verificare l’esito dalla pagina admin_sian_files.php. Dettaglio: ' . $erroreInvio;
        }

    } catch (Throwable $eWs) {
        if ($transazioneWs) {
            mysqli_rollback($link);
        }
        $sianWsErrore = $eWs->getMessage();
        error_log('SIAN OperSiRO preparazione invio (' . ($namefile ?? '') . '): ' . $eWs->getMessage());
    }
}

require("../../library/include/header.php");
$script_transl=HeadMain(0,array('calendarpopup/CalendarPopup'));

$nomeFileCompleto = $namefile;
$nomeFileBase = substr($nomeFileCompleto, 0, -4);
$percorsoFileCorrente = DATA_DIR . 'files/' . $admin_aziend['codice'] . '/sian/' . $nomeFileCompleto;
$numeroRecordAnteprima = 0;
if (is_file($percorsoFileCorrente) && is_readable($percorsoFileCorrente)) {
    $righeAnteprima = @file($percorsoFileCorrente, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($righeAnteprima !== false) {
        $numeroRecordAnteprima = count($righeAnteprima);
    }
}
$canaleFileCorrente = null;
$idRichiestaFileCorrente = null;
$statoFileCorrente = null;
$erroreFileCorrente = null;
$erroreLetturaCanale = '';

$sqlCanaleCorrente = "SELECT canale_invio, id_richiesta, stato_sian, ultimo_errore
                      FROM " . $gTables['sian_file_esiti'] . " WHERE codice_file = ? LIMIT 1";
$stmtCanaleCorrente = mysqli_prepare($link, $sqlCanaleCorrente);
if (!$stmtCanaleCorrente) {
    $erroreLetturaCanale = 'Impossibile verificare il canale già registrato: ' . mysqli_error($link);
} else {
    mysqli_stmt_bind_param($stmtCanaleCorrente, 's', $nomeFileCompleto);
    if (!mysqli_stmt_execute($stmtCanaleCorrente)) {
        $erroreLetturaCanale = 'Impossibile leggere il canale del file: ' . mysqli_stmt_error($stmtCanaleCorrente);
    } else {
        mysqli_stmt_bind_result($stmtCanaleCorrente, $canaleFileCorrente, $idRichiestaFileCorrente, $statoFileCorrente, $erroreFileCorrente);
        $esitoFetchCanale = mysqli_stmt_fetch($stmtCanaleCorrente);
        if ($esitoFetchCanale === false && mysqli_stmt_errno($stmtCanaleCorrente) !== 0) {
            $erroreLetturaCanale = 'Errore durante la lettura del canale del file: ' . mysqli_stmt_error($stmtCanaleCorrente);
        }
    }
    mysqli_stmt_close($stmtCanaleCorrente);
}

$wsConfigurato = trim($ws_sian_username) !== '' && trim($ws_sian_password) !== '' && trim($ws_sian_cuaa) !== '' &&
                 strtoupper(trim($ws_sian_cuaa)) === strtoupper(trim($admin_aziend['codfis'])) &&
                 is_file(__DIR__ . '/icqrfWSOlio.wsdl') && is_readable(__DIR__ . '/icqrfWSOlio.wsdl');
?>
<div class="panel panel-default gaz-table-form">
    <div class="container-fluid">
		<div align="center">
			<p>
			Il file è stato generato. Scegli una sola modalità di trasmissione: download TXT per l'upload manuale oppure invio diretto tramite Web Service.
			</p>
		</div>
        <p class="text-center"><strong>Movimenti contenuti nel TXT:</strong> <?php echo (int)$numeroRecordAnteprima; ?></p>
        <?php if ($sianWsMessaggio !== '') { ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($sianWsMessaggio, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php } ?>
        <?php if ($erroreLetturaCanale !== '') { ?>
            <div class="alert alert-danger"><strong>Trasmissione non disponibile.</strong> <?php echo htmlspecialchars($erroreLetturaCanale, ENT_QUOTES, 'UTF-8'); ?> Nessun canale verrà proposto finché non sarà possibile verificare l'archivio.</div>
        <?php } ?>
        <?php if ($sianWsErrore !== '') { ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($sianWsErrore, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php } ?>
        <?php if ($canaleFileCorrente === 'WS') { ?>
            <div class="alert alert-info">
                <strong>Canale scelto: Web Service.</strong><br>
                ID richiesta: <?php echo htmlspecialchars((string)$idRichiestaFileCorrente, ENT_QUOTES, 'UTF-8'); ?><br>
                Stato: <?php echo htmlspecialchars((string)$statoFileCorrente, ENT_QUOTES, 'UTF-8'); ?><br>
                Il download TXT da questa schermata non è consentito. Il file rimane scaricabile dalla pagina archivio per controllo e debug.
                <?php if (!empty($erroreFileCorrente)) { ?><br><strong>Nota:</strong> <?php echo htmlspecialchars((string)$erroreFileCorrente, ENT_QUOTES, 'UTF-8'); ?><?php } ?>
            </div>
        <?php } elseif ($canaleFileCorrente === 'TXT') { ?>
            <div class="alert alert-info"><strong>Canale scelto: TXT.</strong> Il file è destinato all'upload manuale sul portale SIAN. Il canale Web Service non è più selezionabile per questo file.</div>
        <?php } elseif ($canaleFileCorrente !== null && $canaleFileCorrente !== '') { ?>
            <div class="alert alert-warning">Il file ha un canale di trasmissione non riconosciuto: <?php echo htmlspecialchars((string)$canaleFileCorrente, ENT_QUOTES, 'UTF-8'); ?>. Non è possibile effettuare un nuovo invio.</div>
        <?php } ?>

        <?php if ($erroreLetturaCanale === '' && $canaleFileCorrente !== 'WS' && ($canaleFileCorrente === null || $canaleFileCorrente === '' || $canaleFileCorrente === 'TXT')) { ?>
		<div class="row">
			<div class="col-md-12">
				<div class="form-group">
					<label class="col-sm-4 control-label">Download del file generato:</label>
                    <div class="col-sm-6">
                        <form method="POST" action="../camp/getfilesian.php">
                            <input type="hidden" name="filename" value="<?php echo htmlspecialchars($nomeFileBase, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="ext" value="txt">
                            <input type="hidden" name="company_id" value="<?php echo (int)$admin_aziend['company_id']; ?>">
                            <input type="hidden" name="sian_scelta_canale" value="TXT">
                            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($sianChannelCsrf, ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="submit" class="btn btn-default">
                                <i class="glyphicon glyphicon-file" title="Scarica il file e seleziona il canale TXT"></i>
                                <?php echo htmlspecialchars($nomeFileBase . '.txt', ENT_QUOTES, 'UTF-8'); ?>
                            </button>
                        </form>
                    </div>
				</div>
			</div>
		</div>
        <?php } ?>

        <?php if ($erroreLetturaCanale === '' && ($canaleFileCorrente === null || $canaleFileCorrente === '') && $wsConfigurato && $numeroRecordAnteprima > 0) { ?>
            <div class="row">
                <div class="col-md-12">
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Trasmissione diretta:</label>
                        <div class="col-sm-6">
                            <form method="POST" action="" onsubmit="return confirm('Confermi la trasmissione di <?php echo (int)$numeroRecordAnteprima; ?> movimenti contenuti in questo TXT al SIAN di PRODUZIONE tramite Web Service? Il canale TXT non sarà più selezionabile.');">
                                <input type="hidden" name="ritorno" value="file creato">
                                <input type="hidden" name="namefile" value="<?php echo htmlspecialchars($nomeFileCompleto, ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="hidden" name="sian_azione" value="invia_ws">
                                <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($sianChannelCsrf, ENT_QUOTES, 'UTF-8'); ?>">
                                <button type="submit" class="btn btn-primary">
                                    <span class="glyphicon glyphicon-send"></span> Invia tramite Web Service
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php } elseif ($erroreLetturaCanale === '' && ($canaleFileCorrente === null || $canaleFileCorrente === '') && !$wsConfigurato) { ?>
            <div class="alert alert-warning">Web Service non disponibile: verificare username, password, CUAA e WSDL nella configurazione.</div>
        <?php } elseif ($erroreLetturaCanale === '' && ($canaleFileCorrente === null || $canaleFileCorrente === '') && $wsConfigurato && $numeroRecordAnteprima < 1) { ?>
            <div class="alert alert-warning">Il file non contiene record leggibili: invio Web Service non disponibile.</div>
        <?php } ?>
		<div class="row">
			<div class="col-md-12">
				<div class="form-group">
					<label for="cod_silos" class="col-sm-4 control-label"><?php echo "Accedi al portale dell'olio del SIAN: "; ?></label>
					<p><a  class="btn btn-info btn-md" href="javascript:;" onclick="window.open('<?php echo"https://www.sian.it/icqrfportaleolioAR/start.do";?>', 'titolo', 'menubar=no, toolbar=no, width=800, height=400, left=80%, top=80%, resizable, status, scrollbars=1, location');">
					<img src="../../modules/camp/media/logo_sian.jpg" alt="Logo portale SIAN" title="Vai al portale dell'olio del SIAN" style="max-width:100%">
					</a></p>
				</div>
			</div>
		</div>
		<div class="row">
			<div class="col-md-12">
				<div class="form-group">
						<label for="cod_silos" class="col-sm-4 control-label"><?php echo "PROMEMORIA: "; ?></label>

					<p>AGEA considera come "campagna di commercializzazione" il periodo che va dal <b>1 luglio</b> al <b>30 giugno</b> dell'anno successivo. Quindi, dal primo di luglio, per poter continuare a inserire normalmente le operazioni nel registro, è necessario aver eseguito l'operazione di chiusura della campagna di commercializzazione. Questa operazione non avviene in automatico, deve essere fatta manualmente in qualsiasi momento a partire dal 1 luglio di ogni anno, senza scadenza alcuna. Se non eseguita, non sarà permesso registrare movimenti successivi al 30 giugno, se, invece, viene attivata correttamente non consente più di effettuare inserimenti, modifiche o eliminazioni alle operazioni di registro precedenti al 1 luglio.
					</p>
				</div>
			</div>
		</div>
	</div>
</div>
<span class="navbar-fixed-bottom" style="left:20%; z-index:2000;"> Registro di campagna è un modulo di Antonio Germani</span>
<?php
require("../../library/include/footer.php");
?>
