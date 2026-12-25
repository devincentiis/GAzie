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

// Gestione AJAX: consulta automaticamente il servizio in base al canale già scelto.
if (isset($_POST['sian_ajax']) && $_POST['sian_ajax'] === 'elenco') {

    header('Content-Type: application/json; charset=UTF-8');

    $output = [
        'ok' => false,
        'message' => '',
        'files' => []
    ];

    try {
        $cartellaSian = DATA_DIR . 'files/' . $admin_aziend['codice'] . '/sian/';
        if (!is_dir($cartellaSian)) {
            throw new Exception('Cartella SIAN non trovata.');
        }

        // Elenco dei file locali: vengono consultati soltanto file con canale già scelto.
        $filesLocali = [];
        $handle = opendir($cartellaSian);
        if ($handle === false) {
            throw new Exception('Impossibile leggere la cartella SIAN.');
        }
        while (($file = readdir($handle)) !== false) {
            if (preg_match('/^.+_\d{8}_\d{5}_OPERREGI\.txt$/', $file)) {
                $filesLocali[$file] = true;
            }
        }
        closedir($handle);

        // Leggo i soli invii ancora da consultare. Le righe senza canale non generano chiamate SIAN.
        $sqlPending = "SELECT codice_file, canale_invio, id_richiesta, data_invio, stato_sian
                       FROM " . $gTables['sian_file_esiti'] . "
                       WHERE canale_invio IN ('TXT', 'WS') AND elaborato = 0";
        $resultPending = mysqli_query($link, $sqlPending);
        if ($resultPending === false) {
            throw new Exception('Errore lettura archivio canali SIAN: ' . mysqli_error($link));
        }

        $txtDaConsultare = [];
        $wsDaConsultare = [];
        $dataLimite = date('Ymd', strtotime('-12 months'));

        while ($record = mysqli_fetch_assoc($resultPending)) {
            $file = $record['codice_file'];

            // Consulto soltanto file OPERREGI ancora presenti nell'archivio locale.
            if (!isset($filesLocali[$file]) || !preg_match('/^.+_(\d{8})_\d{5}_OPERREGI\.txt$/', $file, $matches)) {
                continue;
            }

            $dataFile = $matches[1];
            $dataVerifica = DateTime::createFromFormat('!Ymd', $dataFile);
            if (!$dataVerifica || $dataVerifica->format('Ymd') !== $dataFile || $dataFile < $dataLimite) {
                continue;
            }

            if ($record['canale_invio'] === 'TXT') {
                $txtDaConsultare[] = $record;
            } elseif ($record['canale_invio'] === 'WS') {
                $wsDaConsultare[] = $record;
            }
        }
        mysqli_free_result($resultPending);

        if (empty($txtDaConsultare) && empty($wsDaConsultare)) {
            $output['ok'] = true;
            $output['message'] = 'Nessun invio TXT o Web Service in attesa di consultazione.';
            echo json_encode($output, JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Per entrambi i canali servono le credenziali WS per interrogare gli esiti.
        if (trim((string)$ws_sian_username) === '' ||
            trim((string)$ws_sian_password) === '' ||
            trim((string)$ws_sian_cuaa) === '') {
            throw new Exception('Consultazione automatica non disponibile: credenziali Web Service SIAN mancanti.');
        }
        if (!class_exists('SoapClient')) {
            throw new Exception('Estensione PHP SOAP non attiva.');
        }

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
            'http' => ['timeout' => 70]
        ]);

        // Crea un client autenticato per la specifica operazione SIAN.
        $creaClientSian = function ($nomeServizio) use ($fileWsdl, $endpointProduzione, $contesto, $ws_sian_username, $ws_sian_password) {
            $client = new SoapClient($fileWsdl, [
                'location' => $endpointProduzione,
                'trace' => false,
                'exceptions' => true,
                'cache_wsdl' => WSDL_CACHE_NONE,
                'connection_timeout' => 25,
                'soap_version' => SOAP_1_1,
                'stream_context' => $contesto
            ]);

            $auth = new stdClass();
            $auth->username = $ws_sian_username;
            $auth->password = $ws_sian_password;
            $auth->nomeServizio = $nomeServizio;

            $header = new SoapHeader(
                'http://cooperazione.sian.it/schema/SoapAutenticazione',
                'SOAPAutenticazione',
                $auth,
                false
            );
            $client->__setSoapHeaders([$header]);
            return $client;
        };

        $normalizzaLista = function ($value) {
            if ($value === null) return [];
            if (is_array($value)) return $value;
            if (is_object($value)) return [$value];
            return [];
        };

        // ==============================================================
        // CANALE TXT: WSElencoFileUpload e, se necessario, WSElencoEsiti
        // ==============================================================
        if (!empty($txtDaConsultare)) {
            if (trim((string)$id_sian) === '') {
                throw new Exception('ID stabilimento SIAN non configurato: impossibile consultare i file TXT.');
            }

            $clientTxt = $creaClientSian('WSElencoFileUpload');
            $inputTxt = new stdClass();
            $inputTxt->Cuaa = new stdClass();

            if (preg_match('/^\d{11}$/', trim((string)$ws_sian_cuaa))) {
                $inputTxt->Cuaa->CodiceFiscalePersonaGiuridica = trim((string)$ws_sian_cuaa);
            } else {
                $inputTxt->Cuaa->CodiceFiscalePersonaFisica = strtoupper(trim((string)$ws_sian_cuaa));
            }
            $inputTxt->IdStabilimento = (int)$id_sian;
            $inputTxt->DataInizioRicerca = date('dmY', strtotime('-12 months'));
            $inputTxt->DataFineRicerca = date('dmY');

            $rispostaTxt = $clientTxt->__soapCall('WSElencoFileUpload', [$inputTxt]);
            $datiFileUpload = $normalizzaLista($rispostaTxt->DatiFileUpload ?? []);
            $risultatiSian = [];

            foreach ($datiFileUpload as $dato) {
                $codiceFile = trim((string)($dato->CodiceFileUpload ?? ''));
                if ($codiceFile !== '') {
                    $risultatiSian[$codiceFile] = trim((string)($dato->StatoFile ?? ''));
                }
            }

            $sqlAggiornaTxt = "UPDATE " . $gTables['sian_file_esiti'] . "
                               SET stato_sian = ?, esiti_json = ?, data_interrogazione = ?, elaborato = ?, ultimo_errore = ?
                               WHERE codice_file = ? AND canale_invio = 'TXT'";
            $stmtAggiornaTxt = mysqli_prepare($link, $sqlAggiornaTxt);
            if (!$stmtAggiornaTxt) {
                throw new Exception('Errore preparazione aggiornamento esiti TXT: ' . mysqli_error($link));
            }

            $sqlDataTxt = "UPDATE " . $gTables['sian_file_esiti'] . "
                           SET data_interrogazione = ?
                           WHERE codice_file = ? AND canale_invio = 'TXT'";
            $stmtDataTxt = mysqli_prepare($link, $sqlDataTxt);
            if (!$stmtDataTxt) {
                throw new Exception('Errore preparazione aggiornamento consultazione TXT: ' . mysqli_error($link));
            }

            foreach ($txtDaConsultare as $recordTxt) {
                $file = $recordTxt['codice_file'];
                if (!isset($risultatiSian[$file])) {
                    $dataInterrogazione = date('Y-m-d H:i:s');
                    mysqli_stmt_bind_param($stmtDataTxt, 'ss', $dataInterrogazione, $file);
                    mysqli_stmt_execute($stmtDataTxt);
                    $output['files'][] = [
                        'nome' => $file,
                        'canale' => 'TXT',
                        'stato' => 'Non ancora presente nell’elenco SIAN',
                        'numero_esiti' => 0,
                        'elaborato' => 0,
                        'dettagli' => []
                    ];
                    continue;
                }

                $stato = $risultatiSian[$file];
                $statoNormalizzato = strtoupper(trim($stato));
                $esitiJson = null;
                $numeroEsiti = 0;
                $elaborato = 0;
                $ultimoErrore = null;
                $datiErrori = [];

                if ($statoNormalizzato === 'ACQUISITO') {
                    $esitiJson = '[]';
                    $elaborato = 1;
                } elseif (in_array($statoNormalizzato, ['ACQUISITO CON ERRORI', 'RESPINTO'], true)) {
                    try {
                        $clientEsiti = $creaClientSian('WSElencoEsiti');
                        $inputEsiti = new stdClass();
                        $inputEsiti->Cuaa = $inputTxt->Cuaa;
                        $inputEsiti->IdStabilimento = (int)$id_sian;
                        $inputEsiti->CodiceFileUpload = $file;

                        $rispostaEsiti = $clientEsiti->__soapCall('WSElencoEsiti', [$inputEsiti]);
                        if (!is_object($rispostaEsiti)) {
                            throw new Exception('Risposta WSElencoEsiti non valida.');
                        }

                        $datiErrori = $normalizzaLista($rispostaEsiti->DatiErroriEsiti ?? []);
                        $numeroEsiti = count($datiErrori);
                        $esitiJson = json_encode($rispostaEsiti, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        if ($esitiJson === false) {
                            throw new Exception('Errore conversione esiti TXT in JSON: ' . json_last_error_msg());
                        }

                        $descrizioneErrore = trim((string)($rispostaEsiti->DescrizioneErrore ?? ''));
                        if ($descrizioneErrore !== '') {
                            $ultimoErrore = $descrizioneErrore;
                        } else {
                            $elaborato = 1;
                        }
                    } catch (Throwable $e) {
                        $ultimoErrore = $e->getMessage();
                        error_log('SIAN WSElencoEsiti - ' . $file . ': ' . $ultimoErrore);
                    }
                } else {
                    $ultimoErrore = 'Stato SIAN non definitivo: ' . $stato;
                }

                $dataInterrogazione = date('Y-m-d H:i:s');
                mysqli_stmt_bind_param(
                    $stmtAggiornaTxt,
                    'sssiss',
                    $stato,
                    $esitiJson,
                    $dataInterrogazione,
                    $elaborato,
                    $ultimoErrore,
                    $file
                );
                if (!mysqli_stmt_execute($stmtAggiornaTxt)) {
                    throw new Exception('Errore aggiornamento esiti TXT per ' . $file . ': ' . mysqli_stmt_error($stmtAggiornaTxt));
                }

                $output['files'][] = [
                    'nome' => $file,
                    'canale' => 'TXT',
                    'stato' => $stato,
                    'numero_esiti' => $numeroEsiti,
                    'elaborato' => $elaborato,
                    'dettagli' => $datiErrori
                ];
            }
            mysqli_stmt_close($stmtAggiornaTxt);
            mysqli_stmt_close($stmtDataTxt);
        }

        // ==============================================================
        // CANALE WS: GetOperSiRO, raggruppato per giorno di invio
        // ==============================================================
        if (!empty($wsDaConsultare)) {
            $gruppiWs = [];
            foreach ($wsDaConsultare as $recordWs) {
                $idRichiesta = trim((string)($recordWs['id_richiesta'] ?? ''));
                $dataInvioDb = trim((string)($recordWs['data_invio'] ?? ''));
                $dataInvioObj = DateTime::createFromFormat('Y-m-d H:i:s', $dataInvioDb);

                if ($idRichiesta === '' || !$dataInvioObj) {
                    $output['files'][] = [
                        'nome' => $recordWs['codice_file'],
                        'canale' => 'WS',
                        'stato' => 'Dati richiesta incompleti',
                        'numero_esiti' => 0,
                        'elaborato' => 0,
                        'dettagli' => []
                    ];
                    continue;
                }

                $giornoRicerca = $dataInvioObj->format('dmY');
                if (!isset($gruppiWs[$giornoRicerca])) {
                    $gruppiWs[$giornoRicerca] = [];
                }
                $gruppiWs[$giornoRicerca][] = $recordWs;
            }

            $sqlAggiornaWs = "UPDATE " . $gTables['sian_file_esiti'] . "
                              SET stato_sian = ?, esiti_json = ?, data_interrogazione = ?, elaborato = ?, ultimo_errore = ?
                              WHERE codice_file = ? AND canale_invio = 'WS' AND id_richiesta = ?";
            $stmtAggiornaWs = mysqli_prepare($link, $sqlAggiornaWs);
            if (!$stmtAggiornaWs) {
                throw new Exception('Errore preparazione aggiornamento esiti Web Service: ' . mysqli_error($link));
            }

            $sqlDataWs = "UPDATE " . $gTables['sian_file_esiti'] . "
                          SET data_interrogazione = ?
                          WHERE codice_file = ? AND canale_invio = 'WS' AND id_richiesta = ?";
            $stmtDataWs = mysqli_prepare($link, $sqlDataWs);
            if (!$stmtDataWs) {
                throw new Exception('Errore preparazione aggiornamento data consultazione WS: ' . mysqli_error($link));
            }

            // Estrae i dettagli annidati della risposta GetOperSiRO; gestisce oggetto o array singolo/multiplo.
            $estraiEsitiWs = function ($value) use (&$estraiEsitiWs) {
                if (is_object($value)) {
                    if (isset($value->idRichiesta)) return [$value];
                    foreach (['ElencoEsitiElabOperazioni', 'Esiti', 'DettaglioEsitiElabOperazioni'] as $property) {
                        if (isset($value->$property)) {
                            $found = $estraiEsitiWs($value->$property);
                            if (!empty($found)) return $found;
                        }
                    }
                    return [];
                }
                if (is_array($value)) {
                    if (array_key_exists('idRichiesta', $value)) return [(object)$value];
                    foreach (['ElencoEsitiElabOperazioni', 'Esiti', 'DettaglioEsitiElabOperazioni'] as $property) {
                        if (array_key_exists($property, $value)) {
                            $found = $estraiEsitiWs($value[$property]);
                            if (!empty($found)) return $found;
                        }
                    }
                    $found = [];
                    foreach ($value as $element) {
                        $found = array_merge($found, $estraiEsitiWs($element));
                    }
                    return $found;
                }
                return [];
            };

            foreach ($gruppiWs as $giornoRicerca => $recordsGiorno) {
                try {
                    $clientGet = $creaClientSian('GetOperSiRO');
                    $inputGet = new stdClass();
                    $inputGet->DataInizioRicerca = $giornoRicerca;
                    $inputGet->DataFineRicerca = $giornoRicerca;

                    $rispostaGet = $clientGet->__soapCall('GetOperSiRO', [$inputGet]);
                    $esitiGiorno = $estraiEsitiWs($rispostaGet);
                    $indicizzati = [];
                    foreach ($esitiGiorno as $esitoWs) {
                        $id = trim((string)($esitoWs->idRichiesta ?? ''));
                        if ($id !== '') $indicizzati[$id] = $esitoWs;
                    }

                    foreach ($recordsGiorno as $recordWs) {
                        $file = $recordWs['codice_file'];
                        $idRichiesta = trim((string)$recordWs['id_richiesta']);
                        $dataInterrogazione = date('Y-m-d H:i:s');

                        if (!isset($indicizzati[$idRichiesta])) {
                            mysqli_stmt_bind_param($stmtDataWs, 'sss', $dataInterrogazione, $file, $idRichiesta);
                            mysqli_stmt_execute($stmtDataWs);
                            $statoCorrente = trim((string)($recordWs['stato_sian'] ?? ''));
                            if ($statoCorrente === '') $statoCorrente = 'DA ELABORARE';
                            $output['files'][] = [
                                'nome' => $file,
                                'canale' => 'WS',
                                'stato' => $statoCorrente,
                                'numero_esiti' => 0,
                                'elaborato' => 0,
                                'dettagli' => []
                            ];
                            continue;
                        }

                        $esitoWs = $indicizzati[$idRichiesta];
                        $stato = trim((string)($esitoWs->Esito ?? ''));
                        $statoNormalizzato = strtoupper($stato);
                        $statiInAttesa = ['DA ELABORARE', 'IN ELABORAZIONE', 'IN CORSO', 'IN ATTESA DI ELABORAZIONE'];
                        $elaborato = ($stato !== '' && !in_array($statoNormalizzato, $statiInAttesa, true)) ? 1 : 0;

                        $esitiJson = json_encode($esitoWs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        if ($esitiJson === false) {
                            throw new Exception('Errore conversione esito GetOperSiRO in JSON: ' . json_last_error_msg());
                        }

                        $erroriWs = $normalizzaLista($esitoWs->DettaglioErrori->Errore ?? []);
                        $dettagliWs = [];
                        foreach ($erroriWs as $erroreWs) {
                            $dettagliWs[] = [
                                'NumeroRecord' => $erroreWs->NumeProg ?? '',
                                'NumeroCampo' => $erroreWs->CampoErrore ?? '',
                                'DataOperazione' => $esitoWs->DataOper ?? '',
                                'NumeroOperazione' => $esitoWs->NumeOper ?? '',
                                'CodiceOperazione' => $esitoWs->CodiOper ?? '',
                                'CodiceErroreFile' => $erroreWs->CodiceErrore ?? '',
                                'TipoErrore' => $erroreWs->FlagErrore ?? '',
                                'DescrizioneErroreFile' => $erroreWs->DescrizioneErrore ?? ''
                            ];
                        }

                        $ultimoErrore = null;
                        if ($elaborato && $statoNormalizzato !== 'ELABORAZIONE ANDATA A BUON FINE') {
                            $ultimoErrore = 'Esito restituito da SIAN: ' . $stato;
                        }

                        mysqli_stmt_bind_param(
                            $stmtAggiornaWs,
                            'sssisss',
                            $stato,
                            $esitiJson,
                            $dataInterrogazione,
                            $elaborato,
                            $ultimoErrore,
                            $file,
                            $idRichiesta
                        );
                        if (!mysqli_stmt_execute($stmtAggiornaWs)) {
                            throw new Exception('Errore salvataggio esito WS per ' . $file . ': ' . mysqli_stmt_error($stmtAggiornaWs));
                        }

                        $output['files'][] = [
                            'nome' => $file,
                            'canale' => 'WS',
                            'stato' => ($stato !== '' ? $stato : 'Esito non disponibile'),
                            'numero_esiti' => count($dettagliWs),
                            'elaborato' => $elaborato,
                            'dettagli' => $dettagliWs
                        ];
                    }
                } catch (Throwable $e) {
                    error_log('SIAN GetOperSiRO (' . $giornoRicerca . '): ' . $e->getMessage());
                    foreach ($recordsGiorno as $recordWs) {
                        $file = $recordWs['codice_file'];
                        $idRichiesta = trim((string)$recordWs['id_richiesta']);
                        $dataInterrogazione = date('Y-m-d H:i:s');
                        $messaggioErrore = 'Errore consultazione GetOperSiRO: ' . $e->getMessage();
                        $sqlErroreWs = "UPDATE " . $gTables['sian_file_esiti'] . "
                                        SET data_interrogazione = ?, ultimo_errore = ?
                                        WHERE codice_file = ? AND canale_invio = 'WS' AND id_richiesta = ?";
                        $stmtErroreWs = mysqli_prepare($link, $sqlErroreWs);
                        if ($stmtErroreWs) {
                            mysqli_stmt_bind_param($stmtErroreWs, 'ssss', $dataInterrogazione, $messaggioErrore, $file, $idRichiesta);
                            mysqli_stmt_execute($stmtErroreWs);
                            mysqli_stmt_close($stmtErroreWs);
                        }
                        $output['files'][] = [
                            'nome' => $file,
                            'canale' => 'WS',
                            'stato' => 'Errore consultazione',
                            'numero_esiti' => 0,
                            'elaborato' => 0,
                            'dettagli' => []
                        ];
                    }
                }
            }
            mysqli_stmt_close($stmtAggiornaWs);
            mysqli_stmt_close($stmtDataWs);
        }

        $output['ok'] = true;
        $output['message'] = 'Consultazione automatica completata in base al canale di trasmissione registrato.';

    } catch (Throwable $e) {
        error_log('SIAN AJAX consultazione canali: ' . $e->getMessage());
        $output['ok'] = false;
        $output['message'] = $e->getMessage();
    }

    echo json_encode($output, JSON_UNESCAPED_UNICODE);
    exit;
}


// --------------------------------------------------------------------------
// Supporto OperSiRO per la cancellazione dei record di un file già trasmesso WS.
// La conversione mantiene la stessa mappatura dei 49 campi usata in create_sian.php.
// --------------------------------------------------------------------------
function sianAdminWsNumero($fields, $index, $name)
{
    $value = trim((string)($fields[$index] ?? ''));
    if ($value === '') return null;
    if (!preg_match('/^\d+$/', $value)) {
        throw new Exception('Campo numerico non valido: ' . $name . ' = ' . $value);
    }
    return (int)$value;
}

function sianAdminWsTesto($fields, $index)
{
    $value = trim((string)($fields[$index] ?? ''));
    return $value === '' ? null : $value;
}

function sianAdminWsData($fields, $index, $name)
{
    $value = trim((string)($fields[$index] ?? ''));
    if ($value === '') return null;
    if (!preg_match('/^\d{8}$/', $value)) {
        throw new Exception('Formato data non valido nel campo ' . $name . ': ' . $value);
    }
    $date = DateTime::createFromFormat('!dmY', $value);
    if (!$date || $date->format('dmY') !== $value) {
        throw new Exception('Data non valida nel campo ' . $name . ': ' . $value);
    }
    return $value;
}

function sianAdminWsDataOra($fields, $index, $name)
{
    $value = trim((string)($fields[$index] ?? ''));
    if ($value === '') return null;
    if (strlen($value) > 17) {
        throw new Exception('Data/ora troppo lunga nel campo ' . $name);
    }
    return $value;
}

function sianAdminWsOperazioneDaCampiCancellazione($fields, $numeroRiga, $cuaaAtteso, $idStabAtteso)
{
    if (count($fields) !== 49) {
        throw new Exception('Record ' . $numeroRiga . ': attesi 49 campi dati, trovati ' . count($fields) . '.');
    }

    $cuaaRecord = strtoupper(trim((string)$fields[0]));
    if ($cuaaRecord === '' || $cuaaRecord !== strtoupper(trim((string)$cuaaAtteso))) {
        throw new Exception('Record ' . $numeroRiga . ': CUAA non coincidente con la configurazione Web Service.');
    }

    $idRecord = sianAdminWsNumero($fields, 1, 'IdStabilimento');
    if ($idRecord === null || sprintf('%010d', $idRecord) !== sprintf('%010d', (int)$idStabAtteso)) {
        throw new Exception('Record ' . $numeroRiga . ': ID stabilimento non coincidente con la configurazione GAzie.');
    }

    if (trim((string)$fields[48]) !== 'C') {
        throw new Exception('Record ' . $numeroRiga . ': il tipo record non è C (cancellazione).');
    }

    $op = new stdClass();
    $op->Cuaa = new stdClass();
    if (preg_match('/^\d{11}$/', $cuaaRecord)) {
        $op->Cuaa->CodiceFiscalePersonaGiuridica = $cuaaRecord;
    } else {
        $op->Cuaa->CodiceFiscalePersonaFisica = $cuaaRecord;
    }

    $op->IdStabilimento = $idRecord;
    $op->NumeOper = sianAdminWsNumero($fields, 2, 'NumeOper');
    $op->DataOper = sianAdminWsData($fields, 3, 'DataOper');
    $op->NumeDocuGiust = sianAdminWsTesto($fields, 4);
    $op->DataDocuGiust = sianAdminWsData($fields, 5, 'DataDocuGiust');
    $op->CodiOper = trim((string)$fields[6]);
    $op->CodiSoggFcto = sianAdminWsNumero($fields, 7, 'CodiSoggFcto');
    $op->CodiSoggComm = sianAdminWsNumero($fields, 8, 'CodiSoggComm');
    $op->QntaCariOlve = sianAdminWsNumero($fields, 9, 'QntaCariOlve');
    $op->QntaScarOlve = sianAdminWsNumero($fields, 10, 'QntaScarOlve');
    $op->CodiceSilos = sianAdminWsTesto($fields, 11);
    $op->CodiceSilosDest = sianAdminWsTesto($fields, 12);
    $op->IdStabilimentoDest = sianAdminWsNumero($fields, 13, 'IdStabilimentoDest');
    $op->DescCateOlio = sianAdminWsNumero($fields, 14, 'DescCateOlio');
    $op->DescCateOlioFineOper = sianAdminWsNumero($fields, 15, 'DescCateOlioFineOper');
    $op->DescOrigOlioMacr = sianAdminWsNumero($fields, 16, 'DescOrigOlioMacr');
    $op->DescOrigOlioSpec = sianAdminWsTesto($fields, 17);
    $op->DescOrigOlioMacrFineOper = sianAdminWsNumero($fields, 18, 'DescOrigOlioMacrFineOper');
    $op->DescOrigOlioSpecFineOper = sianAdminWsTesto($fields, 19);
    $op->QntaCariSans = sianAdminWsNumero($fields, 20, 'QntaCariSans');
    $op->QntaScarSans = sianAdminWsNumero($fields, 21, 'QntaScarSans');
    $op->QntaCariOlioSfus = sianAdminWsNumero($fields, 22, 'QntaCariOlioSfus');
    $op->QntaScarOlioSfus = sianAdminWsNumero($fields, 23, 'QntaScarOlioSfus');
    $op->QntaCariOlioConf = sianAdminWsNumero($fields, 24, 'QntaCariOlioConf');
    $op->QntaScarOlioConf = sianAdminWsNumero($fields, 25, 'QntaScarOlioConf');
    $op->QntaPerdLavo = sianAdminWsNumero($fields, 26, 'QntaPerdLavo');
    $op->LottOlio = sianAdminWsTesto($fields, 27);
    $op->DescNote = sianAdminWsTesto($fields, 28);
    $op->FlagLavoContTerz = trim((string)$fields[29]);
    $op->FlagIndiPrimSpre = trim((string)$fields[30]);
    $op->FlagIndiPrimSpreFineOper = trim((string)$fields[31]);
    $op->FlagIndiEstrFred = trim((string)$fields[32]);
    $op->FlagIndiEstrFredFineOper = trim((string)$fields[33]);
    $op->FlagBiol = trim((string)$fields[34]);
    $op->FlagBiolFineOper = trim((string)$fields[35]);
    $op->FlagConv = trim((string)$fields[36]);
    $op->FlagConvFineOper = trim((string)$fields[37]);
    $op->FlagNonEtic = trim((string)$fields[38]);
    $op->FlagNonEticFineOper = trim((string)$fields[39]);
    $op->DataRaccOliv = sianAdminWsDataOra($fields, 40, 'DataRaccOliv');
    $op->DataMoliOliv = sianAdminWsDataOra($fields, 41, 'DataMoliOliv');
    $op->Annata = sianAdminWsNumero($fields, 42, 'Annata');
    $op->SeriCollDal = sianAdminWsTesto($fields, 43);
    $op->SeriCollAl = sianAdminWsTesto($fields, 44);
    $op->CapaConf = sianAdminWsNumero($fields, 45, 'CapaConf');
    $op->DataCert = sianAdminWsData($fields, 46, 'DataCert');
    $op->NumeCert = sianAdminWsTesto($fields, 47);
    $op->TipoRecoInvi = 'C';

    if (empty($op->NumeOper) || empty($op->DataOper) || $op->CodiOper === '') {
        throw new Exception('Record ' . $numeroRiga . ': uno o più campi obbligatori non sono validi.');
    }
    return $op;
}

function sianAdminWsPreparaCancellazione($filePath, $cuaaAtteso, $idStabAtteso)
{
    if (!is_file($filePath) || !is_readable($filePath)) {
        throw new Exception('File originale non trovato o non leggibile.');
    }
    $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false || count($lines) < 1) {
        throw new Exception('Il file originale non contiene record.');
    }

    $contenuto = '';
    $operazioni = [];
    foreach ($lines as $indice => $line) {
        $fields = explode(';', rtrim($line, "\r\n"));
        if (count($fields) === 50 && $fields[49] === '') {
            array_pop($fields);
        }
        if (count($fields) !== 49) {
            throw new Exception('Record ' . ($indice + 1) . ': formato TXT non valido.');
        }
        if (trim((string)$fields[48]) !== 'I') {
            throw new Exception('Il file contiene già una cancellazione o un record non I. Non è possibile generare un altro annullamento.');
        }

        $fields[48] = 'C';
        $operazioni[] = sianAdminWsOperazioneDaCampiCancellazione($fields, $indice + 1, $cuaaAtteso, $idStabAtteso);
        $contenuto .= implode(';', $fields) . ";\r\n";
    }

    return ['contenuto' => $contenuto, 'operazioni' => $operazioni, 'numero' => count($operazioni)];
}

function sianAdminWsNomeFileCancellazione($fileOrigine, $cartella, $tabellaEsiti, $link)
{
    if (!preg_match('/^(.+_\d{8})_\d{5}_OPERREGI\.txt$/', $fileOrigine, $matches)) {
        throw new Exception('Nome del file originale non conforme al formato SIAN.');
    }
    $prefisso = $matches[1] . '_';
    $pattern = '/^' . preg_quote($prefisso, '/') . '([0-9]{5})_OPERREGI\.txt$/';
    $massimo = 0;

    $presenti = @scandir($cartella);
    if ($presenti === false) {
        throw new Exception('Impossibile leggere la cartella dei file SIAN.');
    }
    foreach ($presenti as $nome) {
        if (preg_match($pattern, $nome, $m)) {
            $massimo = max($massimo, (int)$m[1]);
        }
    }

    // Considero anche i nomi già archiviati nel DB, inclusi eventuali file rimossi dalla cartella.
    $rs = mysqli_query($link, "SELECT codice_file FROM " . $tabellaEsiti);
    if ($rs === false) {
        throw new Exception('Impossibile verificare i progressivi già archiviati: ' . mysqli_error($link));
    }
    while ($row = mysqli_fetch_assoc($rs)) {
        if (preg_match($pattern, (string)$row['codice_file'], $m)) {
            $massimo = max($massimo, (int)$m[1]);
        }
    }
    mysqli_free_result($rs);

    if ($massimo >= 99999) {
        throw new Exception('Progressivo giornaliero SIAN esaurito.');
    }
    return $prefisso . sprintf('%05d', $massimo + 1) . '_OPERREGI.txt';
}

function sianAdminWsClientOperSiRO($wsdl, $endpoint, $username, $password)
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

function sianAdminWsCancellazioneGiaRegistrata($link, $tabellaEsiti, $fileOrigine)
{
    $sql = "SELECT risposta_invio_json FROM " . $tabellaEsiti . " WHERE canale_invio = 'WS'";
    $rs = mysqli_query($link, $sql);
    if ($rs === false) {
        throw new Exception('Impossibile verificare eventuali cancellazioni Web Service già inviate: ' . mysqli_error($link));
    }
    $trovata = false;
    while ($row = mysqli_fetch_assoc($rs)) {
        $metadata = json_decode((string)($row['risposta_invio_json'] ?? ''), true);
        if (is_array($metadata) && ($metadata['tipo'] ?? '') === 'CANCELLAZIONE' && ($metadata['file_origine'] ?? '') === $fileOrigine) {
            $trovata = true;
            break;
        }
    }
    mysqli_free_result($rs);
    return $trovata;
}

function sianAdminLeggiCanaleFile($link, $tabellaEsiti, $file)
{
    $sql = "SELECT canale_invio, stato_sian, elaborato, id_richiesta FROM " . $tabellaEsiti . " WHERE codice_file = ? LIMIT 1";
    $stmt = mysqli_prepare($link, $sql);
    if (!$stmt) {
        throw new Exception('Errore lettura canale file SIAN: ' . mysqli_error($link));
    }
    mysqli_stmt_bind_param($stmt, 's', $file);
    if (!mysqli_stmt_execute($stmt)) {
        $errore = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);
        throw new Exception('Errore lettura archivio SIAN: ' . $errore);
    }
    mysqli_stmt_bind_result($stmt, $canale, $stato, $elaborato, $idRichiesta);
    $trovato = mysqli_stmt_fetch($stmt);
    mysqli_stmt_close($stmt);
    if (!$trovato) return null;
    return [
        'canale_invio' => $canale,
        'stato_sian' => $stato,
        'elaborato' => (int)$elaborato,
        'id_richiesta' => $idRichiesta
    ];
}

require("../../library/include/header.php");
$script_transl = HeadMain();

$form['delete'] = '';
$form['deletesian'] = '';
$form['deletesian_canale'] = '';
if (empty($_SESSION['sian_admin_files_csrf'])) {
    $_SESSION['sian_admin_files_csrf'] = bin2hex(random_bytes(32));
}
$sianAdminFilesCsrf = $_SESSION['sian_admin_files_csrf'];
$messaggioAzioneSian = '';
$erroreAzioneSian = '';
$cartellaAzioneSian = DATA_DIR . 'files/' . $admin_aziend['codice'] . '/sian/';
$tabellaAzioneSian = $gTables['sian_file_esiti'];

// Cancellazione locale da GAzie: consentita soltanto per file che NON risultano inviati via WS.
if (isset($_POST['confirm'])) {
    $fileConfermato = basename((string)$_POST['confirm']);
    try {
        if (!isset($_POST['sian_admin_files_csrf']) || !hash_equals($sianAdminFilesCsrf, (string)$_POST['sian_admin_files_csrf'])) {
            throw new Exception('Richiesta scaduta o non valida. Ricaricare la pagina.');
        }
        $infoFile = sianAdminLeggiCanaleFile($link, $tabellaAzioneSian, $fileConfermato);
        if ($infoFile && $infoFile['canale_invio'] === 'WS') {
            throw new Exception('Cancellazione locale non consentita: il file è stato trasmesso tramite Web Service. Per annullarlo utilizzare il cestino di cancellazione SIAN dopo l’esito definitivo.');
        }

        $fileDaEliminare = $cartellaAzioneSian . $fileConfermato;
        if (!is_file($fileDaEliminare)) {
            throw new Exception('File da eliminare non trovato nella cartella SIAN.');
        }

        if (substr($fileConfermato, -12) === 'OPERREGI.txt') {
            // Comportamento storico: rimetto a zero lo status dei movimenti SIAN del file cancellato.
            gaz_dbi_put_query($gTables['camp_mov_sian'], "status = '" . $fileConfermato . "'", 'status', '0');
            if (!unlink($fileDaEliminare)) {
                throw new Exception('Impossibile eliminare il file dalla cartella GAzie.');
            }
            $messaggioAzioneSian = 'File eliminato dalla cartella GAzie.';
        } elseif (substr($fileConfermato, -12) === 'ANAGFCTO.txt') {
            $fileContent = @file_get_contents($fileDaEliminare);
            if ($fileContent === false) {
                throw new Exception('Impossibile leggere il file anagrafico.');
            }
            $filerecord = str_split($fileContent, 363);
            foreach ($filerecord as $record) {
                $ana = gaz_dbi_get_row($gTables['anagra'], 'codfis', substr($record, 20, 16));
                if ($ana && isset($ana['id'])) {
                    $id = (int)$ana['id'];
                    gaz_dbi_put_query($gTables['clfoco'], "id_anagra=$id", 'status_SIAN', '0');
                }
            }
            if (!unlink($fileDaEliminare)) {
                throw new Exception('Impossibile eliminare il file anagrafico dalla cartella GAzie.');
            }
            $messaggioAzioneSian = 'File anagrafico eliminato dalla cartella GAzie.';
        }
    } catch (Throwable $e) {
        $erroreAzioneSian = $e->getMessage();
        error_log('SIAN cancellazione locale: ' . $e->getMessage());
    }
}

// Conferma della creazione del file di cancellazione.
// Per TXT mantiene il flusso storico; per WS genera il medesimo TXT e lo trasmette subito con OperSiRO.
if (isset($_POST['confirmsian'])) {
    $fileOrigine = basename((string)$_POST['confirmsian']);
    try {
        if (!isset($_POST['sian_admin_files_csrf']) || !hash_equals($sianAdminFilesCsrf, (string)$_POST['sian_admin_files_csrf'])) {
            throw new Exception('Richiesta scaduta o non valida. Ricaricare la pagina.');
        }
        if (!preg_match('/^[A-Za-z0-9.-]+_\d{8}_\d{5}_OPERREGI\.txt$/', $fileOrigine)) {
            throw new Exception('Nome del file SIAN non valido.');
        }
        $percorsoOrigine = $cartellaAzioneSian . $fileOrigine;
        if (!is_file($percorsoOrigine) || !is_readable($percorsoOrigine)) {
            throw new Exception('File originale non trovato o non leggibile.');
        }
        $infoOrigine = sianAdminLeggiCanaleFile($link, $tabellaAzioneSian, $fileOrigine);
        $canaleOrigine = ($infoOrigine['canale_invio'] ?? '') === 'WS' ? 'WS' : 'TXT';

        if ($canaleOrigine === 'WS') {
            if ((int)$infoOrigine['elaborato'] !== 1) {
                throw new Exception('Non è ancora possibile annullare questo file: SIAN non ha completato l’elaborazione della richiesta originale.');
            }
            $statoOrigine = strtoupper(trim((string)$infoOrigine['stato_sian']));
            if ($statoOrigine === '' || in_array($statoOrigine, ['DA ELABORARE', 'IN ELABORAZIONE', 'IN CORSO', 'IN ATTESA DI ELABORAZIONE', 'INVIO IN CORSO', 'INVIO DA VERIFICARE'], true)) {
                throw new Exception('La richiesta originale non ha ancora un esito definitivo. Attendere la consultazione GetOperSiRO.');
            }
            if (sianAdminWsCancellazioneGiaRegistrata($link, $tabellaAzioneSian, $fileOrigine)) {
                throw new Exception('Per questo file risulta già registrata una richiesta di cancellazione Web Service. Non ripetere l’operazione.');
            }
            if (trim((string)$ws_sian_username) === '' || trim((string)$ws_sian_password) === '' || trim((string)$ws_sian_cuaa) === '') {
                throw new Exception('Credenziali Web Service SIAN mancanti: impossibile inviare la cancellazione.');
            }
            if (trim((string)$id_sian) === '') {
                throw new Exception('ID stabilimento SIAN non configurato.');
            }
            if (strtoupper(trim((string)$ws_sian_cuaa)) !== strtoupper(trim((string)$admin_aziend['codfis']))) {
                throw new Exception('Il CUAA Web Service non coincide con il codice fiscale dell’azienda GAzie.');
            }

            $preparazione = sianAdminWsPreparaCancellazione($percorsoOrigine, $ws_sian_cuaa, $id_sian);
            $nomeFileCancellazione = sianAdminWsNomeFileCancellazione($fileOrigine, $cartellaAzioneSian, $tabellaAzioneSian, $link);
            $percorsoCancellazione = $cartellaAzioneSian . $nomeFileCancellazione;
            if (file_exists($percorsoCancellazione)) {
                throw new Exception('Il file di cancellazione esiste già: nessuna trasmissione effettuata.');
            }

            $endpointProduzione = 'https://cooperazione.sian.it/wsTOAST/services/icqrfWSOlio';
            $clientCancellazione = sianAdminWsClientOperSiRO(__DIR__ . '/icqrfWSOlio.wsdl', $endpointProduzione, $ws_sian_username, $ws_sian_password);
            $idRichiestaCancellazione = strtoupper(trim($ws_sian_cuaa)) . '_GAZIE_WS_CANCEL_' . date('YmdHis') . '_' . strtoupper(bin2hex(random_bytes(3)));
            $dataInvioCancellazione = date('Y-m-d H:i:s');
            $jsonMetadataCancellazione = json_encode([
                'tipo' => 'CANCELLAZIONE',
                'file_origine' => $fileOrigine
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($jsonMetadataCancellazione === false) {
                throw new Exception('Impossibile preparare i dati di riferimento della cancellazione.');
            }

            // Prenoto il file e lo salvo prima della chiamata: in caso di timeout non sarà reinviato automaticamente.
            if (!mysqli_begin_transaction($link)) {
                throw new Exception('Impossibile avviare la transazione per la cancellazione Web Service.');
            }
            $transazioneCancellazione = true;
            $sqlInserisciCancellazione = "INSERT INTO " . $tabellaAzioneSian . "
                (codice_file, canale_invio, data_scelta_canale, id_richiesta, data_invio, stato_sian, elaborato, ultimo_errore, risposta_invio_json)
                VALUES (?, 'WS', ?, ?, ?, 'INVIO IN CORSO', 0, NULL, ?)";
            $stmtInserisciCancellazione = mysqli_prepare($link, $sqlInserisciCancellazione);
            if (!$stmtInserisciCancellazione) {
                throw new Exception('Errore preparazione archivio cancellazione WS: ' . mysqli_error($link));
            }
            mysqli_stmt_bind_param($stmtInserisciCancellazione, 'sssss', $nomeFileCancellazione, $dataInvioCancellazione, $idRichiestaCancellazione, $dataInvioCancellazione, $jsonMetadataCancellazione);
            if (!mysqli_stmt_execute($stmtInserisciCancellazione)) {
                $erroreInserimento = mysqli_stmt_error($stmtInserisciCancellazione);
                mysqli_stmt_close($stmtInserisciCancellazione);
                throw new Exception('Impossibile registrare il file di cancellazione WS: ' . $erroreInserimento);
            }
            mysqli_stmt_close($stmtInserisciCancellazione);

            $byteScritti = @file_put_contents($percorsoCancellazione, $preparazione['contenuto'], LOCK_EX);
            if ($byteScritti === false || $byteScritti !== strlen($preparazione['contenuto'])) {
                throw new Exception('Impossibile salvare il file TXT di cancellazione.');
            }
            if (!mysqli_commit($link)) {
                throw new Exception('Impossibile confermare l’archiviazione della cancellazione Web Service.');
            }
            $transazioneCancellazione = false;

            $inputCancellazione = new stdClass();
            $inputCancellazione->idRichiesta = $idRichiestaCancellazione;
            $inputCancellazione->RichiestaOperazioniInput = new stdClass();
            $inputCancellazione->RichiestaOperazioniInput->OperazioneDettaglioInput = $preparazione['operazioni'];

            try {
                $rispostaCancellazione = $clientCancellazione->__soapCall('OperSiRO', [$inputCancellazione]);
                $esitoImmediatoCancellazione = trim((string)($rispostaCancellazione->Esito ?? ''));
                $messaggioImmediatoCancellazione = trim((string)($rispostaCancellazione->Message ?? ''));
                $statoInizialeCancellazione = ($esitoImmediatoCancellazione === '04') ? 'DA ELABORARE' : 'INVIO DA VERIFICARE';
                $erroreImmediatoCancellazione = ($esitoImmediatoCancellazione === '04') ? null : ('Risposta OperSiRO: Esito ' . $esitoImmediatoCancellazione . ' - ' . $messaggioImmediatoCancellazione);
                $jsonRispostaCancellazione = json_encode([
                    'tipo' => 'CANCELLAZIONE',
                    'file_origine' => $fileOrigine,
                    'risposta_OperSiRO' => $rispostaCancellazione
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($jsonRispostaCancellazione === false) {
                    $jsonRispostaCancellazione = $jsonMetadataCancellazione;
                }

                $sqlAggiornaCancellazione = "UPDATE " . $tabellaAzioneSian . "
                    SET stato_sian = ?, risposta_invio_json = ?, ultimo_errore = ?, elaborato = 0
                    WHERE codice_file = ? AND canale_invio = 'WS' AND id_richiesta = ?";
                $stmtAggiornaCancellazione = mysqli_prepare($link, $sqlAggiornaCancellazione);
                if (!$stmtAggiornaCancellazione) {
                    throw new Exception('Richiesta trasmessa, ma impossibile preparare il salvataggio della risposta: ' . mysqli_error($link));
                }
                mysqli_stmt_bind_param($stmtAggiornaCancellazione, 'sssss', $statoInizialeCancellazione, $jsonRispostaCancellazione, $erroreImmediatoCancellazione, $nomeFileCancellazione, $idRichiestaCancellazione);
                if (!mysqli_stmt_execute($stmtAggiornaCancellazione)) {
                    $erroreAggiornamento = mysqli_stmt_error($stmtAggiornaCancellazione);
                    mysqli_stmt_close($stmtAggiornaCancellazione);
                    throw new Exception('Richiesta trasmessa, ma impossibile salvare la risposta immediata: ' . $erroreAggiornamento);
                }
                mysqli_stmt_close($stmtAggiornaCancellazione);

                $messaggioAzioneSian = 'File di cancellazione creato e trasmesso tramite Web Service: ' . $preparazione['numero'] . ' movimenti. Esito immediato ' . $esitoImmediatoCancellazione . ($messaggioImmediatoCancellazione !== '' ? ' - ' . $messaggioImmediatoCancellazione : '') . '. ID richiesta: ' . $idRichiestaCancellazione . '. L’esito definitivo sarà consultato automaticamente.';
            } catch (Throwable $eInvioCancellazione) {
                $erroreInvioCancellazione = $eInvioCancellazione->getMessage();
                $jsonErroreCancellazione = json_encode([
                    'tipo' => 'CANCELLAZIONE',
                    'file_origine' => $fileOrigine,
                    'errore_invio' => $erroreInvioCancellazione
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $sqlErroreCancellazione = "UPDATE " . $tabellaAzioneSian . "
                    SET stato_sian = 'INVIO DA VERIFICARE', ultimo_errore = ?, risposta_invio_json = ?, elaborato = 0
                    WHERE codice_file = ? AND canale_invio = 'WS' AND id_richiesta = ?";
                $stmtErroreCancellazione = mysqli_prepare($link, $sqlErroreCancellazione);
                if ($stmtErroreCancellazione) {
                    mysqli_stmt_bind_param($stmtErroreCancellazione, 'ssss', $erroreInvioCancellazione, $jsonErroreCancellazione, $nomeFileCancellazione, $idRichiestaCancellazione);
                    mysqli_stmt_execute($stmtErroreCancellazione);
                    mysqli_stmt_close($stmtErroreCancellazione);
                }
                error_log('SIAN OperSiRO cancellazione (' . $nomeFileCancellazione . ', ' . $idRichiestaCancellazione . '): ' . $erroreInvioCancellazione);
                $erroreAzioneSian = 'Il file TXT di cancellazione è stato creato e archiviato, ma la risposta SOAP non è certa. NON ripetere l’invio: consultare GetOperSiRO. ID richiesta: ' . $idRichiestaCancellazione . '. Dettaglio: ' . $erroreInvioCancellazione;
            }

        } else {
            // CANALE TXT: mantiene il comportamento storico di creazione del file di cancellazione.
            $fileContent = @file_get_contents($percorsoOrigine);
            if ($fileContent === false) {
                throw new Exception('Impossibile leggere il file originale.');
            }
            $fileField = explode(';', $fileContent);
            $i = 0;
            foreach ($fileField as $a) {
                $i++;
                if ($i % 49 == 0) {
                    if ($fileField[$i - 1] === 'C') {
                        throw new Exception('Il file è già di cancellazione.');
                    }
                    $fileField[$i - 1] = 'C';
                }
            }
            $fileContent = implode(';', $fileField);
            $nomeFileNuovo = sianAdminWsNomeFileCancellazione($fileOrigine, $cartellaAzioneSian, $tabellaAzioneSian, $link);
            $percorsoNuovo = $cartellaAzioneSian . $nomeFileNuovo;
            if (file_exists($percorsoNuovo)) {
                throw new Exception('Il file di cancellazione esiste già: ' . $nomeFileNuovo);
            }

            $dataSceltaTxt = date('Y-m-d H:i:s');
            if (!mysqli_begin_transaction($link)) {
                throw new Exception('Impossibile avviare la transazione per il file di cancellazione TXT.');
            }
            $transazioneTxt = true;
            $sqlInserisciTxt = "INSERT INTO " . $tabellaAzioneSian . "
                (codice_file, canale_invio, data_scelta_canale, elaborato)
                VALUES (?, 'TXT', ?, 0)";
            $stmtInserisciTxt = mysqli_prepare($link, $sqlInserisciTxt);
            if (!$stmtInserisciTxt) {
                throw new Exception('Errore preparazione archiviazione cancellazione TXT: ' . mysqli_error($link));
            }
            mysqli_stmt_bind_param($stmtInserisciTxt, 'ss', $nomeFileNuovo, $dataSceltaTxt);
            if (!mysqli_stmt_execute($stmtInserisciTxt)) {
                $erroreInserimentoTxt = mysqli_stmt_error($stmtInserisciTxt);
                mysqli_stmt_close($stmtInserisciTxt);
                throw new Exception('Impossibile archiviare il file di cancellazione TXT: ' . $erroreInserimentoTxt);
            }
            mysqli_stmt_close($stmtInserisciTxt);
            $byteScrittiTxt = @file_put_contents($percorsoNuovo, $fileContent, LOCK_EX);
            if ($byteScrittiTxt === false || $byteScrittiTxt !== strlen($fileContent)) {
                throw new Exception('Impossibile salvare il file TXT di cancellazione.');
            }
            if (!mysqli_commit($link)) {
                throw new Exception('Impossibile confermare l’archiviazione del file di cancellazione TXT.');
            }
            $transazioneTxt = false;
            $messaggioAzioneSian = 'Creato il file TXT di cancellazione ' . $nomeFileNuovo . '. Scaricalo dall’archivio e caricalo sul portale SIAN come di consueto.';
        }
    } catch (Throwable $e) {
        if (!empty($transazioneCancellazione) || !empty($transazioneTxt)) {
            mysqli_rollback($link);
        }
        // Se un file è stato scritto ma la transazione non è stata confermata, lo rimuovo.
        if (isset($percorsoCancellazione) && is_file($percorsoCancellazione) && !empty($transazioneCancellazione)) {
            @unlink($percorsoCancellazione);
        }
        if (isset($percorsoNuovo) && is_file($percorsoNuovo) && !empty($transazioneTxt)) {
            @unlink($percorsoNuovo);
        }
        $erroreAzioneSian = $e->getMessage();
        error_log('SIAN creazione file cancellazione (' . $fileOrigine . '): ' . $e->getMessage());
    }
}

// Primo click sui cestini: preparo la richiesta di conferma dopo aver verificato il canale.
if (isset($_POST['del'])) {
    $fileSelezionato = basename((string)($_POST['first'] ?? ''));
    try {
        if (!isset($_POST['sian_admin_files_csrf']) || !hash_equals($sianAdminFilesCsrf, (string)$_POST['sian_admin_files_csrf'])) {
            throw new Exception('Richiesta scaduta o non valida. Ricaricare la pagina.');
        }
        if (!preg_match('/^[A-Za-z0-9.-]+_\d{8}_\d{5}_OPERREGI\.txt$/', $fileSelezionato)) {
            throw new Exception('File SIAN selezionato non valido.');
        }
        $infoSelezionato = sianAdminLeggiCanaleFile($link, $tabellaAzioneSian, $fileSelezionato);
        if ($_POST['del'] === 'delsian') {
            if (!is_file($cartellaAzioneSian . $fileSelezionato)) {
                throw new Exception('File SIAN selezionato non trovato.');
            }
            if ($infoSelezionato && $infoSelezionato['canale_invio'] === 'WS') {
                if ((int)$infoSelezionato['elaborato'] !== 1 || in_array(strtoupper(trim((string)$infoSelezionato['stato_sian'])), ['DA ELABORARE', 'IN ELABORAZIONE', 'IN CORSO', 'IN ATTESA DI ELABORAZIONE', 'INVIO IN CORSO', 'INVIO DA VERIFICARE'], true)) {
                    throw new Exception('Annullamento Web Service non ancora disponibile: attendere l’esito definitivo della richiesta originale.');
                }
                if (sianAdminWsCancellazioneGiaRegistrata($link, $tabellaAzioneSian, $fileSelezionato)) {
                    throw new Exception('Per questo file risulta già registrata una richiesta di cancellazione Web Service. Non ripetere l’operazione.');
                }
                $form['deletesian_canale'] = 'WS';
            } else {
                $form['deletesian_canale'] = 'TXT';
            }
            $form['deletesian'] = $fileSelezionato;
        } elseif ($_POST['del'] === 'del') {
            if ($infoSelezionato && $infoSelezionato['canale_invio'] === 'WS') {
                throw new Exception('Cancellazione locale da GAzie non consentita per un file trasmesso tramite Web Service.');
            }
            $form['delete'] = $fileSelezionato;
        }
    } catch (Throwable $e) {
        $erroreAzioneSian = $e->getMessage();
        error_log('SIAN richiesta azione archivio: ' . $e->getMessage());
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

$sql = "SELECT codice_file, canale_invio, id_richiesta, data_invio,
               stato_sian, esiti_json, elaborato, ultimo_errore
        FROM " . $gTables['sian_file_esiti'];

$result = mysqli_query($link, $sql);

if ($result) {

    while ($row = mysqli_fetch_assoc($result)) {

        $dettaglio = json_decode($row['esiti_json'] ?? '', true);
        $righeEsiti = [];

        if (($row['canale_invio'] ?? '') === 'TXT' && isset($dettaglio['DatiErroriEsiti'])) {
            $righeEsiti = $dettaglio['DatiErroriEsiti'];
            if (isset($righeEsiti['NumeroRecord'])) {
                $righeEsiti = [$righeEsiti];
            }
            if (!is_array($righeEsiti)) {
                $righeEsiti = [];
            }
        } elseif (($row['canale_invio'] ?? '') === 'WS' && isset($dettaglio['DettaglioErrori']['Errore'])) {
            $erroriWs = $dettaglio['DettaglioErrori']['Errore'];
            if (isset($erroriWs['NumeProg']) || isset($erroriWs['CodiceErrore']) || isset($erroriWs['DescrizioneErrore'])) {
                $erroriWs = [$erroriWs];
            }
            if (!is_array($erroriWs)) {
                $erroriWs = [];
            }
            foreach ($erroriWs as $erroreWs) {
                $righeEsiti[] = [
                    'NumeroRecord' => $erroreWs['NumeProg'] ?? '',
                    'NumeroCampo' => $erroreWs['CampoErrore'] ?? '',
                    'DataOperazione' => $dettaglio['DataOper'] ?? '',
                    'NumeroOperazione' => $dettaglio['NumeOper'] ?? '',
                    'CodiceOperazione' => $dettaglio['CodiOper'] ?? '',
                    'CodiceErroreFile' => $erroreWs['CodiceErrore'] ?? '',
                    'TipoErrore' => $erroreWs['FlagErrore'] ?? '',
                    'DescrizioneErroreFile' => $erroreWs['DescrizioneErrore'] ?? ''
                ];
            }
        }

        $sian_archivio[$row['codice_file']] = [
            'canale' => $row['canale_invio'] ?? '',
            'id_richiesta' => $row['id_richiesta'] ?? '',
            'data_invio' => $row['data_invio'] ?? '',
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
<?php if ($messaggioAzioneSian !== '') { ?>
    <div class="alert alert-success"><?php echo htmlspecialchars($messaggioAzioneSian, ENT_QUOTES, 'UTF-8'); ?></div>
<?php } ?>
<?php if ($erroreAzioneSian !== '') { ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($erroreAzioneSian, ENT_QUOTES, 'UTF-8'); ?></div>
<?php } ?>


<form method="POST" enctype="multipart/form-data">
<input type="hidden" name="sian_admin_files_csrf" value="<?php echo htmlspecialchars($sianAdminFilesCsrf, ENT_QUOTES, 'UTF-8'); ?>">
<input type="hidden" name="first" id="sian-file-selected" value="">
<div class="panel panel-default gaz-table-form">
    <div class="container-fluid">
		<div align="center" class="lead"><h1>Gestione dei file creati per l'upload al SIAN</h1></div>
		  <table class="col-md-12 table-bordered table-striped table-condensed cf">
		<thead class="cf">
	<tr>
	<th class="col-md-7">Nome file</th>
	<th class="col-md-2">Giorno di creazione</th>
	<th class="col-md-2">tipo</th>
	<th class="col-md-1">Canale</th>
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
	if (strlen($form['deletesian']) > 0) {
            ?>
            <tr>
                <td class="bg-warning">
                    <?php if ($form['deletesian_canale'] === 'WS') { ?>
                        <strong>ATTENZIONE:</strong> confermi di voler annullare su SIAN tutti i movimenti del file <?php echo htmlspecialchars($form['deletesian'], ENT_QUOTES, 'UTF-8'); ?>?
                        Verrà creato il TXT di cancellazione e trasmesso immediatamente tramite Web Service.
                    <?php } else { ?>
                        Conferma di voler creare un file SIAN che annulli questo: <?php echo htmlspecialchars($form['deletesian'], ENT_QUOTES, 'UTF-8'); ?>
                    <?php } ?>
                    <input type="submit" name="confirmsian" title="Conferma creazione della cancellazione" value="<?php echo htmlspecialchars($form['deletesian'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-xs btn-elimina">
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
            $sian_canale_html = '<span class="text-muted">Non scelto</span>';

            if (isset($sian_archivio[$file])) {
                $datoSian = $sian_archivio[$file];

                if ($datoSian['canale'] === 'TXT') {
                    $sian_canale_html = '<span class="label label-info">TXT</span>';
                } elseif ($datoSian['canale'] === 'WS') {
                    $sian_canale_html = '<span class="label label-primary">WS</span>';
                }

                $statoVisualizzato = trim((string)$datoSian['stato']);
                if ($statoVisualizzato !== '') {
                    $classe = 'label-default';
                    $statoMaiuscolo = strtoupper($statoVisualizzato);

                    if (in_array($statoMaiuscolo, ['ACQUISITO', 'ELABORAZIONE ANDATA A BUON FINE'], true)) {
                        $classe = 'label-success';
                    } elseif (in_array($statoMaiuscolo, ['ACQUISITO CON ERRORI'], true)) {
                        $classe = 'label-warning';
                    } elseif ($statoMaiuscolo === 'RESPINTO' || strpos($statoMaiuscolo, 'NON ANDATA A BUON FINE') !== false) {
                        $classe = 'label-danger';
                    }
					$testoStato = in_array( $statoMaiuscolo, ['ACQUISITO', 'ELABORAZIONE ANDATA A BUON FINE'], true) ? 'COMPLETATO CON SUCCESSO' : $statoVisualizzato;
                    $sian_stato_html = '<span class="label ' . $classe . '">' . htmlspecialchars($testoStato, ENT_QUOTES, 'UTF-8') . '</span>';
                } elseif (!empty($datoSian['errore'])) {
                    $sian_stato_html = '<span class="label label-warning">Errore consultazione</span>';
                }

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
                <td data-title="Canale"><?php echo $sian_canale_html; ?></td>
				<td data-sian-file="<?php echo htmlspecialchars($file, ENT_QUOTES, 'UTF-8'); ?>">
					<?php echo $sian_stato_html . $sian_dettaglio_html; ?>
				</td>
				<td data-title="Scarica">
				<a href="../camp/getfilesian.php?filename=<?php echo substr($file,0,-4);?>&folder=&ext=txt&company_id=<?php echo $admin_aziend['company_id'];?>">
				<i class="glyphicon glyphicon-file" title="Scarica il file appena generato">
				</i></a></td>
				<?php
                $canaleRiga = $sian_archivio[$file]['canale'] ?? '';
                $elaboratoRiga = (int)($sian_archivio[$file]['elaborato'] ?? 0);
                $tipoRecordRiga = trim((string)($fileField[48] ?? ''));
                $fileAzioneHtml = htmlspecialchars($file, ENT_QUOTES, 'UTF-8');
                ?>
                <?php if ($canaleRiga !== 'WS') { ?>
                    <td align="center">
                        <button type="submit"
                                onclick="document.getElementById('sian-file-selected').value=this.dataset.sianFile;"
                                data-sian-file="<?php echo $fileAzioneHtml; ?>"
                                title="Elimina da GAzie" name="del" value="del"
                                class="btn btn-xs btn-elimina">
                            <span class="glyphicon glyphicon-trash"></span>
                        </button>
                    </td>
                <?php } else { ?>
                    <td align="center">
                        <span class="text-muted" title="File trasmesso via Web Service: eliminazione locale non consentita.">—</span>
                    </td>
                <?php } ?>

                <?php if (substr($filetoread, -12) === 'OPERREGI.txt' && $tipoRecordRiga === 'I') { ?>
                    <td align="center">
                        <?php if ($canaleRiga === 'WS' && $elaboratoRiga !== 1) { ?>
                            <button type="button" class="btn btn-xs btn-default" disabled
                                    title="Disponibile dopo l’esito definitivo di GetOperSiRO">
                                <span class="glyphicon glyphicon-trash"></span>
                            </button>
                        <?php } else { ?>
                            <button type="submit"
                                    onclick="document.getElementById('sian-file-selected').value=this.dataset.sianFile;"
                                    data-sian-file="<?php echo $fileAzioneHtml; ?>"
                                    title="<?php echo ($canaleRiga === 'WS') ? 'Crea e trasmetti la cancellazione tramite Web Service' : 'Crea file di cancellazione'; ?>"
                                    name="del" value="delsian" class="btn btn-xs btn-default">
                                <span class="glyphicon glyphicon-trash"></span>
                            </button>
                        <?php } ?>
                    </td>
                <?php } elseif (substr($filetoread, -12) === 'OPERREGI.txt') { ?>
                    <td align="center">
                        <span class="text-muted" title="Il file è già una cancellazione.">—</span>
                    </td>
                <?php } ?>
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

					if (file.stato === 'ACQUISITO' || file.stato === 'ELABORAZIONE ANDATA A BUON FINE') {
						badge.className = 'label label-success';
					} else if (file.stato === 'ACQUISITO CON ERRORI') {
						badge.className = 'label label-warning';
					} else if (file.stato === 'RESPINTO' || String(file.stato).toUpperCase().indexOf('NON ANDATA A BUON FINE') !== -1) {
						badge.className = 'label label-danger';
					} else {
						badge.className = 'label label-default';
					}

					badge.textContent = (file.stato === 'ACQUISITO' || file.stato === 'ELABORAZIONE ANDATA A BUON FINE') ? 'COMPLETATO CON SUCCESSO' : file.stato;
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
