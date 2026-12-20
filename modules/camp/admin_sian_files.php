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
// >> gestione dei file .txt di upload per il SIAN <<

require("../../library/include/datlib.inc.php");
require ("../../modules/magazz/lib.function.php");
$admin_aziend = checkAdmin();
$id_sian = gaz_dbi_get_row($gTables['company_config'], 'var', 'id_sian')['val'];
$ws_sian_username = gaz_dbi_get_row($gTables['company_config'], 'var', 'ws_sian_username')['val'];
$ws_sian_cuaa = gaz_dbi_get_row($gTables['company_config'], 'var', 'ws_sian_cuaa')['val'];

$rsdec = gaz_dbi_query("SELECT AES_DECRYPT(FROM_BASE64(val),'" . $_SESSION['aes_key'] . "') FROM " . $gTables['company_config'] . " WHERE var = 'ws_sian_password'");
$rdec = gaz_dbi_fetch_row($rsdec);
$ws_sian_password = $rdec[0] ? htmlspecialchars_decode($rdec[0]) : '';

// Gestione richiesta AJAX per aggiornamento stati SIAN
if (isset($_POST['sian_ajax']) && $_POST['sian_ajax'] === 'elenco') {

    header('Content-Type: application/json; charset=UTF-8');

    $output = [
        'ok' => false,
        'message' => '',
        'files' => []
    ];
	// Verifico se l'azienda ha attivato il Web Service SIAN
	if (		
		trim((string)$ws_sian_username) === '' ||
		trim((string)$ws_sian_password) === '' ||
		trim((string)$ws_sian_cuaa) === ''
	) {
		$output['ok'] = true;
		$output['message'] = 'Consultazione automatica SIAN non attiva per questa azienda.';
		echo json_encode($output, JSON_UNESCAPED_UNICODE);
		exit;
	}

    try {
        if (!class_exists('SoapClient')) {
            throw new Exception('Estensione PHP SOAP non attiva.');
        }

        $cartellaSian = DATA_DIR . 'files/' . $admin_aziend['codice'] . '/sian/';

        if (!is_dir($cartellaSian)) {
            throw new Exception('Cartella SIAN non trovata.');
        }

        // Recupero i file locali OPERREGI
        $filesLocali = [];

        $handle = opendir($cartellaSian);

        if ($handle === false) {
            throw new Exception('Impossibile leggere la cartella SIAN.');
        }

        while (($file = readdir($handle)) !== false) {
            if (preg_match('/^.+_\d{8}_\d{5}_OPERREGI\.txt$/', $file)) {
                $filesLocali[] = $file;
            }
        }

        closedir($handle);

        // Recupero i file già elaborati
        $sql = "SELECT codice_file
                FROM " . $gTables['sian_file_esiti'] . "
                WHERE elaborato = 1";

        $result = mysqli_query($link, $sql);

        if ($result === false) {
            throw new Exception('Errore lettura archivio esiti: ' . mysqli_error($link));
        }

        $filesArchiviati = [];

        while ($row = mysqli_fetch_assoc($result)) {
            $filesArchiviati[$row['codice_file']] = true;
        }

        // Prima elaborazione: considero solo gli ultimi 12 mesi
        $dataLimite = date('Ymd', strtotime('-12 months'));

        $filesDaInterrogare = [];

        foreach ($filesLocali as $file) {

            preg_match('/^.+_(\d{8})_\d{5}_OPERREGI\.txt$/', $file, $matches);

            $dataFile = $matches[1];

            $dataVerifica = DateTime::createFromFormat('!Ymd', $dataFile);

            if (!$dataVerifica || $dataVerifica->format('Ymd') !== $dataFile) {
                continue;
            }

            if ($dataFile < $dataLimite) {
				continue;
			}

            if (!isset($filesArchiviati[$file])) {
                $filesDaInterrogare[] = $file;
            }
        }

        // Nessun nuovo file: non contatto SIAN
        if (empty($filesDaInterrogare)) {

            $output['ok'] = true;
            $output['message'] = 'Nessun nuovo file da verificare: nessuna chiamata SIAN eseguita.';

        } else {

            // Verifico la configurazione
            if (empty($id_sian) || empty($ws_sian_username) ||
                $ws_sian_password === '' || empty($ws_sian_cuaa)) {
                throw new Exception('Configurazione Web Service SIAN incompleta.');
            }

            // Connessione SOAP
            $endpointProduzione = 'https://cooperazione.sian.it/wsTOAST/services/icqrfWSOlio';
            $fileWsdl = __DIR__ . '/icqrfWSOlio.wsdl';

            if (!is_file($fileWsdl) || !is_readable($fileWsdl)) {
                throw new Exception('WSDL SIAN non trovato o non leggibile.');
            }

            ini_set('default_socket_timeout', '70');

            $contesto = stream_context_create([
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true
                ],
                'http' => [
                    'timeout' => 70
                ]
            ]);

            $client = new SoapClient($fileWsdl, [
                'location' => $endpointProduzione,
                'trace' => true,
                'exceptions' => true,
                'cache_wsdl' => WSDL_CACHE_NONE,
                'connection_timeout' => 25,
                'soap_version' => SOAP_1_1,
                'stream_context' => $contesto
            ]);

            // Autenticazione
            $auth = new stdClass();
            $auth->username = $ws_sian_username;
            $auth->password = $ws_sian_password;
            $auth->nomeServizio = 'WSElencoFileUpload';

            $soapHeader = new SoapHeader(
                'http://cooperazione.sian.it/schema/SoapAutenticazione',
                'SOAPAutenticazione',
                $auth,
                false
            );

            $client->__setSoapHeaders([$soapHeader]);

            // Parametri richiesta
            $input = new stdClass();
            $input->Cuaa = new stdClass();

            if (preg_match('/^\d{11}$/', $ws_sian_cuaa)) {
                $input->Cuaa->CodiceFiscalePersonaGiuridica = $ws_sian_cuaa;
            } else {
                $input->Cuaa->CodiceFiscalePersonaFisica = strtoupper($ws_sian_cuaa);
            }

            $input->IdStabilimento = $id_sian;
            $input->DataInizioRicerca = date('dmY', strtotime('-12 months'));
            $input->DataFineRicerca = date('dmY');

            // Chiamata WSElencoFileUpload
            $risposta = $client->__soapCall('WSElencoFileUpload', [$input]);

            $datiFileUpload = $risposta->DatiFileUpload ?? [];

            if (is_object($datiFileUpload)) {
                $datiFileUpload = [$datiFileUpload];
            }

            // Indicizzo i risultati SIAN per nome file
			$risultatiSian = [];

			foreach ($datiFileUpload as $dato) {

				$codiceFile = trim((string)($dato->CodiceFileUpload ?? ''));

				if ($codiceFile !== '') {
					$risultatiSian[$codiceFile] = trim((string)($dato->StatoFile ?? ''));
				}
			}

			// Preparo l'archiviazione degli esiti
			$sqlSalva = "INSERT INTO " . $gTables['sian_file_esiti'] . "
				(codice_file, stato_sian, esiti_json, data_interrogazione, elaborato, ultimo_errore)
				VALUES (?, ?, ?, ?, ?, ?)
				ON DUPLICATE KEY UPDATE
					stato_sian = VALUES(stato_sian),
					esiti_json = VALUES(esiti_json),
					data_interrogazione = VALUES(data_interrogazione),
					elaborato = VALUES(elaborato),
					ultimo_errore = VALUES(ultimo_errore)";

			$stmtSalva = mysqli_prepare($link, $sqlSalva);

			if (!$stmtSalva) {
				throw new Exception('Errore preparazione archiviazione SIAN: ' . mysqli_error($link));
			}

			// Elaboro esclusivamente i file locali ancora da verificare
			foreach ($filesDaInterrogare as $file) {

				// Il file locale non risulta ancora nell'elenco SIAN
				if (!isset($risultatiSian[$file])) {

					$output['files'][] = [
						'nome' => $file,
						'stato' => 'Non presente nell’elenco SIAN',
						'numero_esiti' => 0
					];

					// Non lo archivio: verrà ricontrollato alla prossima visita
					continue;
				}

				$stato = $risultatiSian[$file];
				$statoNormalizzato = strtoupper(trim($stato));

				$esitiJson = null;
				$numeroEsiti = 0;
				$elaborato = 0;
				$ultimoErrore = null;
				$datiErrori = [];
				
				// Caso 1: acquisito senza errori
				if ($statoNormalizzato === 'ACQUISITO') {

					$esitiJson = '[]';
					$elaborato = 1;

				}

				// Caso 2: acquisito con errori oppure respinto
				elseif (in_array($statoNormalizzato, [
					'ACQUISITO CON ERRORI',
					'RESPINTO'
				], true)) {

					try {

						// Autenticazione specifica WSElencoEsiti
						$authEsiti = new stdClass();
						$authEsiti->username = $ws_sian_username;
						$authEsiti->password = $ws_sian_password;
						$authEsiti->nomeServizio = 'WSElencoEsiti';

						$soapHeaderEsiti = new SoapHeader(
							'http://cooperazione.sian.it/schema/SoapAutenticazione',
							'SOAPAutenticazione',
							$authEsiti,
							false
						);

						$client->__setSoapHeaders([$soapHeaderEsiti]);

						// Parametri WSElencoEsiti
						$inputEsiti = new stdClass();
						$inputEsiti->Cuaa = $input->Cuaa;
						$inputEsiti->IdStabilimento = $id_sian;
						$inputEsiti->CodiceFileUpload = $file;

						// Chiamata SOAP
						$rispostaEsiti = $client->__soapCall(
							'WSElencoEsiti',
							[$inputEsiti]
						);

						if (!is_object($rispostaEsiti)) {
							throw new Exception('Risposta WSElencoEsiti non valida.');
						}

						// Numero delle segnalazioni restituite
						$datiErrori = $rispostaEsiti->DatiErroriEsiti ?? [];

						if (is_object($datiErrori)) {
							$datiErrori = [$datiErrori];
						}

						if (!is_array($datiErrori)) {
							$datiErrori = [];
						}

						$numeroEsiti = count($datiErrori);

						// Conservo l'intera risposta originale
						$esitiJson = json_encode(
							$rispostaEsiti,
							JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
						);

						if ($esitiJson === false) {
							throw new Exception('Errore conversione esiti in JSON: ' . json_last_error_msg());
						}

						// Eventuale errore generale restituito dal servizio
						$descrizioneErrore = trim((string)($rispostaEsiti->DescrizioneErrore ?? ''));

						if ($descrizioneErrore !== '') {

							$ultimoErrore = $descrizioneErrore;
							$elaborato = 0;

						} else {

							$elaborato = 1;
						}

					} catch (Throwable $e) {

						// Il dettaglio non è stato recuperato: riproveremo
						$ultimoErrore = $e->getMessage();
						$elaborato = 0;

						error_log(
							'SIAN WSElencoEsiti - ' . $file . ': ' . $ultimoErrore
						);
					}

				}

				// Eventuale stato SIAN non ancora definitivo o non riconosciuto
				else {

					$ultimoErrore = 'Stato SIAN non definitivo: ' . $stato;
					$elaborato = 0;
				}

				// Salvo o aggiorno il risultato nella tabella aziendale
				$dataInterrogazione = date('Y-m-d H:i:s');

				if (!mysqli_stmt_bind_param(
					$stmtSalva,
					'ssssis',
					$file,
					$stato,
					$esitiJson,
					$dataInterrogazione,
					$elaborato,
					$ultimoErrore
				)) {
					throw new Exception('Errore associazione parametri archiviazione SIAN.');
				}

				if (!mysqli_stmt_execute($stmtSalva)) {
					throw new Exception('Errore salvataggio esiti SIAN: ' . mysqli_stmt_error($stmtSalva));
				}

				// Risultato da restituire alla pagina
				$output['files'][] = [
					'nome' => $file,
					'stato' => $stato,
					'numero_esiti' => $numeroEsiti,
					'elaborato' => $elaborato,
					'dettagli' => $datiErrori
				];
			}

			mysqli_stmt_close($stmtSalva);

			$output['ok'] = true;
			$output['message'] = 'Consultazione SIAN completata. Stati ed esiti archiviati.';
        }

    } catch (Throwable $e) {

        error_log('SIAN AJAX WSElencoFileUpload: ' . $e->getMessage());

        $output['ok'] = false;
        $output['message'] = $e->getMessage();
    }

    echo json_encode($output, JSON_UNESCAPED_UNICODE);
    exit;
}

require("../../library/include/header.php");
$script_transl = HeadMain();

if ( isset($_POST['confirm'])){ // cancello il file dalla cartella di GAzie
	$filetodelete=DATA_DIR."files/".$admin_aziend['codice']."/sian/".$_POST['confirm'];
	if (substr($_POST['confirm'],-12) == "OPERREGI.txt"){
		// rimetto a zero lo status dei movimenti SIAN del file cancellato
		gaz_dbi_put_query($gTables['camp_mov_sian'], "status = '". $_POST['confirm']. "'", 'status', "0");
		// poi cancello il file
		unlink ($filetodelete);
		unset ($_POST,$form);
	}
	if (isset($_POST['confirm']) AND substr($_POST['confirm'],-12) == "ANAGFCTO.txt"){
		$fileContent=@file_get_contents($filetodelete); // prendo il contenuto del file
		$filerecord=str_split ($fileContent,363);
		foreach ($filerecord as $record) { // prendo l'ID anagrafica corrispondente
			$ana = gaz_dbi_get_row($gTables['anagra'],"codfis",substr($record,20,16));
			$id=$ana['id'];// rimetto a zero lo status_SIAN
			gaz_dbi_put_query($gTables['clfoco'],"id_anagra=$id","status_SIAN","0");
		}
		unlink ($filetodelete);
		unset ($_POST,$form);
	}
}

if (isset ($_POST['confirmsian'])){ // creo il file di cancellazione da inviare al SIAN
	$filetodelete=DATA_DIR."files/".$admin_aziend['codice']."/sian/".$_POST['confirmsian'];
	$fileContent=@file_get_contents($filetodelete); // prendo il contenuto dell'ultimo file da modificare
	$fileField=explode (";",$fileContent);
	$i = 0;
	foreach ($fileField as $a) { // ciclo gli elementi
		$i++;
		if ($i % 49 == 0) { // sostituisco ogni 49 elementi che corrisponde al tipo di record inviato: C=cancellazione
			if ($fileField[$i-1]=="C"){
				echo "<script type='text/javascript'>alert('errore il file è già di cancellazione!');</script>";$err="err"; break; // errore il file è già di cancellazione
			} else {
				$fileField[$i-1]="C";
			}
		}
	}
	if (!isset($err)){
		$fileContent=implode (";",$fileField);
		$nameContent=explode("_",$_POST['confirmsian']);
		$progrfile=intval($nameContent[2])+1;
		$nameContent[2]=sprintf ("%05d",$progrfile);
		$namefile=implode("_",$nameContent);
		$myfile = fopen(DATA_DIR."files/".$admin_aziend['codice']."/sian/".$namefile, "w") or die("Unable to open file!");
		fwrite($myfile, $fileContent);
		fclose($myfile);
	}
}

$form['delete']="";
$form['deletesian']="";
if (isset ($_POST['del'])){
	if ($_POST['del']=="delsian"){
		$form['deletesian']=$_POST['first'];
	} else {
		$form['delete']=$_POST['first'];
	}
}

// prendo tutti i file della cartella sian
if ($handle = opendir(DATA_DIR.'files/'.$admin_aziend['codice'].'/sian/')){
	while ($file = readdir($handle)){
		if ($file == '.' || $file == '..') {
			continue;
		}
		$files[]=$file;
	}
	closedir($handle);
	if (isset($files)){
		sort($files);
	}
}

// Recupero gli esiti SIAN già archiviati
$sian_archivio = [];

$sql = "SELECT codice_file, stato_sian, esiti_json, elaborato, ultimo_errore
        FROM " . $gTables['sian_file_esiti'];

$result = mysqli_query($link, $sql);

if ($result) {

    while ($row = mysqli_fetch_assoc($result)) {

        $dettaglio = json_decode($row['esiti_json'], true);
        $righeEsiti = [];

        if (isset($dettaglio['DatiErroriEsiti'])) {

            $righeEsiti = $dettaglio['DatiErroriEsiti'];

            // Normalizzo il caso di un solo risultato
            if (isset($righeEsiti['NumeroRecord'])) {
                $righeEsiti = [$righeEsiti];
            }

            if (!is_array($righeEsiti)) {
                $righeEsiti = [];
            }
        }

        $sian_archivio[$row['codice_file']] = [
            'stato' => $row['stato_sian'],
            'elaborato' => (int)$row['elaborato'],
            'numero_esiti' => count($righeEsiti),
            'dettagli' => $righeEsiti,
            'errore' => $row['ultimo_errore']
        ];
    }

} else {
    error_log('SIAN: errore lettura archivio: ' . mysqli_error($link));
}
?>
<div id="sian-ajax-status" class="alert alert-info">
    Verifica automatica SIAN in attesa...
</div>


<form method="POST" enctype="multipart/form-data">
<div class="panel panel-default gaz-table-form">
    <div class="container-fluid">
		<div align="center" class="lead"><h1>Gestione dei file creati per l'upload al SIAN</h1></div>
		  <table class="col-md-12 table-bordered table-striped table-condensed cf">
		<thead class="cf">
	<tr>
	<th class="col-md-7">Nome file</th>
	<th class="col-md-2">Giorno di creazione</th>
	<th class="col-md-2">tipo</th>
	<th class="col-md-2">Stato SIAN</th>
	<th class="col-md-1">Scarica</th>
	</tr>
	</thead>
	<tbody>
	<?php
	if (strlen($form['delete'])>0){
			?>
			<tr>
				<td class="bg-danger">Conferma la cancellazione da GAzie di
				<input type="submit" name="confirm" title="clicca per confermare" value="<?php echo $form['delete']; ?>" class="btn btn-xs  btn-elimina">
				</td>
				<td>
				<input type="submit" name="null" value="Annulla">
				</td>
			</tr>
	<?php
	}
	if (strlen($form['deletesian'])>0){
			?>
			<tr>
				<td class="bg-warning">Conferma di voler creare un file SIAN che annulli questo:
				<input type="submit" name="confirmsian" title="clicca per confermare" value="<?php echo $form['deletesian']; ?>" class="btn btn-xs  btn-elimina">
				</td>
				<td>
				<input type="submit" name="null" value="Annulla">
				</td>
			</tr>
	<?php
	}
	if (isset($files)){ // se ci sono files
		foreach (array_reverse($files) as $file){
			$filetoread=DATA_DIR."files/".$admin_aziend['codice']."/sian/".$file;
			$fileContent=@file_get_contents($filetoread); // prendo il contenuto del file
			$fileField=explode (";",$fileContent);
			if (substr($filetoread,-12) == "OPERREGI.txt"){
				if ($fileField[48]=="I"){
					$filetype="Inser. mov.";
				} else {
					$filetype="Canc. mov.";
				}
			}
			if (substr($filetoread,-12) == "ANAGFCTO.txt"){
				$filetype="Anagr.";
			}
			$data=explode("_",$file);
			$gio = substr($data[1],6,2);
			$mes = substr($data[1],4,2);
			$ann = substr($data[1],0,4);
			
			$sian_stato_html = '<span class="text-muted">Da verificare</span>';
			$sian_dettaglio_html = '';

			if (isset($sian_archivio[$file]) && $sian_archivio[$file]['elaborato'] == 1) {

				$datoSian = $sian_archivio[$file];

				$classe = 'label-default';

				if ($datoSian['stato'] == 'ACQUISITO') {
					$classe = 'label-success';
				} elseif ($datoSian['stato'] == 'ACQUISITO CON ERRORI') {
					$classe = 'label-warning';
				} elseif ($datoSian['stato'] == 'RESPINTO') {
					$classe = 'label-danger';
				}

				$sian_stato_html = '<span class="label ' . $classe . '">' .
					htmlspecialchars($datoSian['stato'], ENT_QUOTES, 'UTF-8') .
					'</span>';

				if ($datoSian['numero_esiti'] > 0) {
					$jsonDettagli = json_encode(
						$datoSian['dettagli'],
						JSON_UNESCAPED_UNICODE |
						JSON_HEX_APOS |
						JSON_HEX_QUOT |
						JSON_HEX_TAG |
						JSON_HEX_AMP
					);

					if ($jsonDettagli === false) {
						$jsonDettagli = '[]';
					}

					$sian_dettaglio_html =
						' <a href="#" class="sian-apri-esiti" ' .
						'data-sian-file="' . htmlspecialchars($file, ENT_QUOTES, 'UTF-8') . '" ' .
						'data-sian-esiti="' . htmlspecialchars($jsonDettagli, ENT_QUOTES, 'UTF-8') . '" ' .
						'title="Apri dettaglio segnalazioni" ' .
						'style="font-weight:bold; text-decoration:underline; cursor:pointer;">' .
						'(' . (int)$datoSian['numero_esiti'] . ')' .
						'</a>';
				}
			}
			
			?>
			<tr>
				<td data-title="Code"><?php echo $file;?></td>
				<td data-title="Giorno"><?php echo $gio,"-",$mes,"-",$ann;?></td>
				<td data-title="Tipo"><?php echo $filetype;?></td>
				<td data-sian-file="<?php echo htmlspecialchars($file, ENT_QUOTES, 'UTF-8'); ?>">
					<?php echo $sian_stato_html . $sian_dettaglio_html; ?>
				</td>
				<td data-title="Scarica">
				<a href="../camp/getfilesian.php?filename=<?php echo substr($file,0,-4);?>&folder=&ext=txt&company_id=<?php echo $admin_aziend['company_id'];?>">
				<i class="glyphicon glyphicon-file" title="Scarica il file appena generato">
				</i></a></td>
				<?php
				if (!isset($first)){
					?>
					<td align="center">
					<button type="submit" onclick = "this.form.submit();" title="Elimina da GAzie" name="del" value="del" class="btn btn-xs  btn-elimina" >
					<span class="glyphicon glyphicon-trash"></span>
					</button>
          <input type="hidden" name="first" value="<?php echo $file;?>">
					</td>
					<?php if (substr($filetoread,-12) == "OPERREGI.txt"){ ?>
					<td align="center">
					<button type="submit" onclick = "this.form.submit();" title="crea file di cancellazione" name="del" value="delsian" class="btn btn-xs btn-default" >
					<span class="glyphicon glyphicon-trash"></span>
					</button>
          <input type="hidden" name="first" value="<?php echo $file;?>">
					</td>
					<?php }?>
				<?php
					$first=1;
				}
				?>
			</tr>
			<?php
		}
	}
	?>
	</tbody>
	</table>
	</div>
</div>
</form>
<span class="navbar-fixed-bottom" style="left:20%; z-index:2000;"> Registro di campagna è un modulo di Antonio Germani</span>

<!-- Finestra dettaglio esiti SIAN -->
<div class="modal fade" id="sianEsitiModal" tabindex="-1" role="dialog"
     aria-labelledby="sianEsitiModalLabel">

    <div class="modal-dialog modal-lg" role="document"
         style="width:95%; max-width:1400px;">

        <div class="modal-content">

            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">
                    <span>&times;</span>
                </button>

                <h4 class="modal-title" id="sianEsitiModalLabel">
                    Dettaglio esiti SIAN
                </h4>
            </div>

            <div class="modal-body" style="max-height:70vh; overflow-y:auto;">

                <div class="table-responsive">

                    <table class="table table-bordered table-striped table-condensed">

                        <thead>
                            <tr>
                                <th>Record</th>
                                <th>Campo</th>
                                <th>Data operazione</th>
                                <th>N. operazione</th>
                                <th>Tipo operazione</th>
                                <th>Codice errore</th>
                                <th>Tipo errore</th>
                                <th>Descrizione</th>
                            </tr>
                        </thead>

                        <tbody id="sianEsitiCorpo"></tbody>

                    </table>

                </div>

            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-default"
                        data-dismiss="modal">
                    Chiudi
                </button>
            </div>

        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
	
	// Apertura dettaglio segnalazioni SIAN
	document.addEventListener('click', function(event) {

		const link = event.target.closest('.sian-apri-esiti');

		if (!link) {
			return;
		}

		event.preventDefault();

		let dettagli = [];

		try {
			dettagli = JSON.parse(link.dataset.sianEsiti || '[]');
		} catch (e) {
			dettagli = [];
		}

		const corpo = document.getElementById('sianEsitiCorpo');
		corpo.textContent = '';

		document.getElementById('sianEsitiModalLabel').textContent =
			'Esiti SIAN - ' + link.dataset.sianFile;

		dettagli.forEach(esito => {

			const tr = document.createElement('tr');

			const campi = [
				esito.NumeroRecord,
				esito.NumeroCampo,
				esito.DataOperazione,
				esito.NumeroOperazione,
				esito.CodiceOperazione,
				esito.CodiceErroreFile,
				esito.TipoErrore,
				esito.DescrizioneErroreFile
			];

			campi.forEach((valore, indice) => {

				const td = document.createElement('td');
				td.textContent = valore ?? '';

				// La descrizione deve poter andare a capo liberamente
				if (indice === 7) {
					td.style.minWidth = '350px';
				}

				// Evidenzio la gravità dell'esito
				if (indice === 6) {
					if (valore === 'BLOCCANTE') {
						td.className = 'text-danger';
						td.style.fontWeight = 'bold';
					} else if (valore === 'WARNING') {
						td.className = 'text-warning';
					}
				}

				tr.appendChild(td);
			});

			corpo.appendChild(tr);
		});

		$('#sianEsitiModal').modal('show');
	});

    const box = document.getElementById('sian-ajax-status');

    fetch(window.location.href, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: 'sian_ajax=elenco'
    })
    .then(response => response.json())
    .then(data => {

        box.className = data.ok ? 'alert alert-info' : 'alert alert-danger';
        box.textContent = '';

        const titolo = document.createElement('strong');
        titolo.textContent = 'Verifica automatica SIAN';
        box.appendChild(titolo);

        const messaggio = document.createElement('div');
        messaggio.textContent = data.message;
        box.appendChild(messaggio);

        if (Array.isArray(data.files)) {

            data.files.forEach(file => {

				const celle = document.querySelectorAll('[data-sian-file]');

				celle.forEach(td => {

					if (td.dataset.sianFile !== file.nome) {
						return;
					}

					td.textContent = '';

					const badge = document.createElement('span');

					if (file.stato === 'ACQUISITO') {
						badge.className = 'label label-success';
					} else if (file.stato === 'ACQUISITO CON ERRORI') {
						badge.className = 'label label-warning';
					} else if (file.stato === 'RESPINTO') {
						badge.className = 'label label-danger';
					} else {
						badge.className = 'label label-default';
					}

					badge.textContent = file.stato;
					td.appendChild(badge);

					if (file.numero_esiti > 0) {

						const numero = document.createElement('strong');
						numero.textContent = ' (' + file.numero_esiti + ')';
						td.appendChild(numero);
					}

					const dettagli = Array.isArray(file.dettagli) ? file.dettagli : [];
					if (dettagli.length > 0) {
						const link = document.createElement('a');
						link.href = '#';
						link.className = 'sian-apri-esiti';
						link.dataset.sianFile = file.nome;
						link.dataset.sianEsiti = JSON.stringify(dettagli);

						link.textContent = ' (' + file.numero_esiti + ')';
						link.title = 'Apri dettaglio segnalazioni';
						link.style.fontWeight = 'bold';
						link.style.textDecoration = 'underline';
						link.style.cursor = 'pointer';

						td.appendChild(link);
					}
					
				});
			});
        }
    })
    .catch(error => {
        box.className = 'alert alert-danger';
        box.textContent = 'Errore nella richiesta automatica SIAN: ' + error.message;
    });

});
</script>

<?php

require("../../library/include/footer.php");
?>
