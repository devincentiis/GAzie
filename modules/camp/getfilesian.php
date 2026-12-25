<?php
/*
  --------------------------------------------------------------------------
  GAzie - Gestione Azienda
  Copyright (C) 2004-present - Antonio De Vincentiis Montesilvano (PE)
  (https://www.devincentiis.it)
  <https://gazie.sourceforge.net>
  --------------------------------------------------------------------------
  REGISTRO DI CAMPAGNA è un modulo creato per GAzie da Antonio Germani,
  Massignano (AP)
  --------------------------------------------------------------------------
  Download dei file SIAN.

  GET  : download semplice dall'archivio, senza modificare il canale.
  POST : scelta TXT dalla schermata di generazione; registra il canale TXT.
  --------------------------------------------------------------------------
*/

require("../../library/include/datlib.inc.php");
$admin_aziend = checkAdmin();

/** Mostra un errore senza usare HTTP_REFERER non verificato. */
function sianDownloadError($message, $status = 400)
{
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><title>Download SIAN</title></head>';
    echo '<body style="font-family:Arial,sans-serif;padding:24px;">';
    echo '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
    echo '<p><button type="button" onclick="window.history.back();">Torna indietro</button></p>';
    echo '</body></html>';
    exit;
}

$metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$parametri = ($metodo === 'POST') ? $_POST : $_GET;

// Il download è limitato all'azienda attualmente selezionata in GAzie.
$companyId = isset($parametri['company_id']) ? (int)$parametri['company_id'] : 0;
$companyCorrente = isset($admin_aziend['company_id']) ? (int)$admin_aziend['company_id'] : 0;

if ($companyId <= 0 || $companyId !== $companyCorrente) {
    sianDownloadError('Azienda non valida o non corrispondente alla sessione GAzie.', 403);
}

// Nome base ed estensione sono validati separatamente per impedire path traversal.
$baseName = isset($parametri['filename']) ? (string)$parametri['filename'] : '';
$ext = isset($parametri['ext']) ? strtolower((string)$parametri['ext']) : '';

if (!preg_match('/\A[A-Za-z0-9_-]{1,120}\z/D', $baseName) || $ext !== 'txt') {
    sianDownloadError('Nome o formato del file non valido.');
}

$fileName = $baseName . '.' . $ext;
$cartella = DATA_DIR . 'files/' . $companyId . '/sian/';
$percorsoCartella = realpath($cartella);
$percorsoFile = realpath($cartella . $fileName);

if ($percorsoCartella === false || $percorsoFile === false ||
    !is_file($percorsoFile) || !is_readable($percorsoFile) ||
    strpos($percorsoFile, $percorsoCartella . DIRECTORY_SEPARATOR) !== 0) {
    sianDownloadError('Impossibile scaricare il file: il file non esiste o non è leggibile.', 404);
}

// --------------------------------------------------------------------------
// POST dalla schermata di generazione: selezione irrevocabile del canale TXT.
// GET dall'archivio: solo download, nessuna modifica al database.
// --------------------------------------------------------------------------
if ($metodo === 'POST' && isset($_POST['sian_scelta_canale'])) {

    if ($_POST['sian_scelta_canale'] !== 'TXT') {
        sianDownloadError('Modalità di trasmissione non riconosciuta.');
    }

    // Il canale TXT può essere scelto soltanto per un file di registro OPERREGI.
    if (substr($fileName, -12) !== 'OPERREGI.txt') {
        sianDownloadError('La scelta del canale TXT è ammessa soltanto per i file OPERREGI.');
    }

    // Token generato dalla pagina di generazione e conservato nella sessione GAzie.
    $csrfRicevuto = (string)($_POST['csrf'] ?? '');
    $csrfAtteso = (string)($_SESSION['sian_file_channel_csrf'] ?? '');
    if ($csrfAtteso === '' || $csrfRicevuto === '' || !hash_equals($csrfAtteso, $csrfRicevuto)) {
        sianDownloadError('Richiesta scaduta o non valida. Ricaricare la pagina di generazione.', 403);
    }

    $tabella = $gTables['sian_file_esiti'];
    $transazioneAvviata = false;

    try {
        if (!mysqli_begin_transaction($link)) {
            throw new Exception('Impossibile avviare la transazione per la scelta del canale TXT.');
        }
        $transazioneAvviata = true;

        // Crea il record solo se non esiste già. Non sovrascrive mai un canale esistente.
        $sqlInserisci = "INSERT IGNORE INTO {$tabella}
                         (codice_file, canale_invio, data_scelta_canale, elaborato)
                         VALUES (?, 'TXT', NOW(), 0)";
        $stmtInserisci = mysqli_prepare($link, $sqlInserisci);
        if (!$stmtInserisci) {
            throw new Exception('Errore preparazione registrazione canale TXT: ' . mysqli_error($link));
        }
        mysqli_stmt_bind_param($stmtInserisci, 's', $fileName);
        if (!mysqli_stmt_execute($stmtInserisci)) {
            $errore = mysqli_stmt_error($stmtInserisci);
            mysqli_stmt_close($stmtInserisci);
            throw new Exception('Errore registrazione canale TXT: ' . $errore);
        }
        mysqli_stmt_close($stmtInserisci);

        // Blocca la riga e verifica che il canale non sia già stato scelto come WS.
        $sqlLeggi = "SELECT canale_invio FROM {$tabella} WHERE codice_file = ? FOR UPDATE";
        $stmtLeggi = mysqli_prepare($link, $sqlLeggi);
        if (!$stmtLeggi) {
            throw new Exception('Errore preparazione verifica canale: ' . mysqli_error($link));
        }
        mysqli_stmt_bind_param($stmtLeggi, 's', $fileName);
        if (!mysqli_stmt_execute($stmtLeggi)) {
            $errore = mysqli_stmt_error($stmtLeggi);
            mysqli_stmt_close($stmtLeggi);
            throw new Exception('Errore verifica canale: ' . $errore);
        }
        mysqli_stmt_bind_result($stmtLeggi, $canaleEsistente);
        $rigaTrovata = mysqli_stmt_fetch($stmtLeggi);
        mysqli_stmt_close($stmtLeggi);

        if (!$rigaTrovata) {
            throw new Exception('Impossibile recuperare la registrazione del file SIAN.');
        }

        if ($canaleEsistente === null || $canaleEsistente === '') {
            $sqlCompleta = "UPDATE {$tabella}
                            SET canale_invio = 'TXT', data_scelta_canale = NOW()
                            WHERE codice_file = ? AND (canale_invio IS NULL OR canale_invio = '')";
            $stmtCompleta = mysqli_prepare($link, $sqlCompleta);
            if (!$stmtCompleta) {
                throw new Exception('Errore preparazione scelta TXT: ' . mysqli_error($link));
            }
            mysqli_stmt_bind_param($stmtCompleta, 's', $fileName);
            if (!mysqli_stmt_execute($stmtCompleta)) {
                $errore = mysqli_stmt_error($stmtCompleta);
                mysqli_stmt_close($stmtCompleta);
                throw new Exception('Errore salvataggio scelta TXT: ' . $errore);
            }
            if (mysqli_stmt_affected_rows($stmtCompleta) !== 1) {
                mysqli_stmt_close($stmtCompleta);
                throw new Exception('La scelta del canale TXT non è stata registrata: il canale potrebbe essere stato scelto contemporaneamente da un’altra richiesta.');
            }
            mysqli_stmt_close($stmtCompleta);
            $canaleEsistente = 'TXT';
        }

        if ($canaleEsistente !== 'TXT') {
            throw new Exception('Per questo file è già stato scelto il canale Web Service. Il download dalla schermata di generazione non è consentito.');
        }

        if (!mysqli_commit($link)) {
            throw new Exception('Errore conferma della scelta del canale TXT.');
        }
        $transazioneAvviata = false;

    } catch (Throwable $e) {
        if ($transazioneAvviata) {
            mysqli_rollback($link);
        }
        error_log('SIAN download - scelta canale TXT (' . $fileName . '): ' . $e->getMessage());
        sianDownloadError($e->getMessage(), 409);
    }

} elseif ($metodo !== 'GET') {
    sianDownloadError('Metodo di richiesta non supportato.', 405);
}

// GET dall'archivio: arriva qui senza scrivere o aggiornare alcun dato.
$mime = 'text/plain; charset=UTF-8';
$dimensione = filesize($percorsoFile);

if ($dimensione === false) {
    sianDownloadError('Impossibile determinare la dimensione del file.', 500);
}

if (ob_get_level()) {
    while (ob_get_level()) {
        ob_end_clean();
    }
}

header('Cache-Control: private, no-store, must-revalidate');
header('Pragma: no-cache');
header('Content-Description: File Transfer');
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header('Content-Length: ' . $dimensione);
header('Content-Type: ' . $mime);
header('Content-Transfer-Encoding: binary');

readfile($percorsoFile);
exit;
?>
