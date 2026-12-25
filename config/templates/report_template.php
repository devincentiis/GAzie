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
  scriva   alla   Free  Software Foundation,  Inc.,   59
  Temple Place, Suite 330, Boston, MA 02111-1307 USA Stati Uniti.
  --------------------------------------------------------------------------
 */
class Report_template extends TCPDF {

  public $logo, $colore, $link, $intesta1, $intesta2, $intesta3, $intesta4, $n_page, $luogo_data, $cover, $titoloCorrente;
  public array $colonneCorrenti = [];
  public array $barraTitoloCorrente = [];
  private array $statoPagine = [];

  public function AddPage($orientation = '', $format = '', $keepmargins = false, $tocpage = false) {
    if ($this->page == 0 && empty($this->pagegroups)) {
      $this->startPageGroup();
    }
    $paginaPrecedente = $this->PageNo();
    parent::AddPage($orientation, $format, $keepmargins, $tocpage);

    // Eredita i progressivi se la pagina precedente era rimasta vuota
    if ($paginaPrecedente > 0 && !isset($this->statoPagine[$paginaPrecedente]['barra_riporti']) ) {
      $prec = $this->statoPagine[$paginaPrecedente - 1] ?? ['barra_riporti' =>[]];
      $this->statoPagine[$paginaPrecedente]['barra_riporti'] = $prec['barra_riporti'];
    }

    // Fotografa titolo e struttura colonne attivi al momento in cui nasce la pagina
    $paginaAttuale = $this->PageNo();
    $this->statoPagine[$paginaAttuale]['barra_titolo'] = $this->barraTitoloCorrente;
    $this->statoPagine[$paginaAttuale]['titolo']  = $this->titoloCorrente;
    $this->statoPagine[$paginaAttuale]['colonne'] = $this->colonneCorrenti;
  }

  public function aggiornaStatoPagina($barra_riporti=[]): void {
    $paginaAttuale = $this->PageNo();
    $this->statoPagine[$paginaAttuale]['barra_titolo'] = $this->barraTitoloCorrente;
    $this->statoPagine[$paginaAttuale]['titolo']  = $this->titoloCorrente;
    $this->statoPagine[$paginaAttuale]['colonne'] = $this->colonneCorrenti;
    $this->statoPagine[$paginaAttuale]['barra_riporti'] = $barra_riporti;
  }

  public function setCover($cover_data = false) {
    $this->cover = $cover_data;
  }

  public function setVars($admin_aziend, $titoloCorrente = false, $luogo_data = 1, $n_page = true, $file_title = '') {
    global $gazTimeFormatter,$gazTime;
    $this->logo = $admin_aziend['image'];
    if (!empty($admin_aziend['web_url'])) {
      $this->link = $admin_aziend['web_url'];
    } else {
      $this->link = '../config/admin_aziend.php';
    }
    $this->colore = $admin_aziend['colore'];
    $this->intesta1 = $admin_aziend['ragso1'] . ' ' . $admin_aziend['ragso2'];
    $this->intesta2 = $admin_aziend['indspe'] . ' ' . sprintf("%05d", $admin_aziend['capspe']) . ' ' . $admin_aziend['citspe'] . ' (' . $admin_aziend['prospe'] . ')';
    $this->intesta3 = 'Tel.' . $admin_aziend['telefo'] . ' C.F.:' . $admin_aziend['codfis'] . ' P.I.:' . $admin_aziend['pariva'];
    $this->intesta4 = $admin_aziend['e_mail'];
    if ($luogo_data === 1) { // se viene passato a 1 stampo luogo_data di systema
      $gazTimeFormatter->setPattern('dd MMMM yyyy');
      $this->luogo_data = $admin_aziend['citspe'] . ", lì " . $gazTimeFormatter->format($gazTime);
    } elseif (!empty($luogo_data)) {  // opp. uso quello passato
      $this->luogo_data = $luogo_data;
    } else {  // altrimenti non lo stampo
      $this->luogo_data = '';
    }
    $this->n_page = $n_page;
    $this->titoloCorrente = $titoloCorrente;
    $this->SetCreator('GAzie - ' . $this->intesta1);
    $this->SetTitle($file_title);
    $this->SetAuthor($this->intesta4);
    $this->SetHeaderMargin(5);
    $this->SetTopMargin(43);
    $this->SetAutoPageBreak(TRUE, 25);
    $this->SetFooterMargin(23);
  }

  function Header() {
    $this->SetFillColor(hexdec(substr($this->colore, 0, 2)), hexdec(substr($this->colore, 2, 2)), hexdec(substr($this->colore, 4, 2)));
    $paginaCorrente = $this->PageNo();
    $statoAttuale   = $this->statoPagine[$paginaCorrente] ?? [];
    $titolo  = $statoAttuale['titolo']  ?? $this->titoloCorrente;
    $colonne = $statoAttuale['colonne'] ?? $this->colonneCorrenti;
    $barra_titolo = $statoAttuale['barra_titolo'] ?? $this->barraTitoloCorrente;

    $this->SetFillColor(hexdec(substr($this->colore, 0, 2)), hexdec(substr($this->colore, 2, 2)), hexdec(substr($this->colore, 4, 2)));
    $src = imagecreatefromstring($this->logo);
    $w = imagesx($src);
    $h = imagesy($src);
    $bg = imagecreatetruecolor($w, $h);
    $white = imagecolorallocate($bg, 255, 255, 255); // Cambia RGB se lo sfondo non è bianco
    imagefill($bg, 0, 0, $white);
    imagecopy($bg, $src, 0, 0, 0, 0, $w, $h);
    ob_start();
    imagejpeg($bg, null, 90);
    $cleanImg = ob_get_clean();
    imagedestroy($src);
    imagedestroy($bg);
    if (isset($this->cover)) { // se viene passata la copertina
      $this->Image('@'.$cleanImg, 80, 80, 40, 0, '', $this->link);
      $this->SetFont('helvetica', '', 18);
      $this->SetXY(10, 130);
      $this->Cell(190, 6, $this->intesta1, 0, 2, 'C', 0, '', 1);
      $this->SetFont('helvetica', '', 12);
      $this->Cell(190, 6, $this->intesta2, 0, 2, 'C');
      $this->Cell(190, 6, $this->intesta3, 0, 2, 'C');
      $this->SetXY(55, 160);
      $this->SetFont('helvetica', '', 30);
      $this->MultiCell(100, 16, $this->cover, 1, 'C', 1);
    } else {
      // PARTE FISSA CHE NON PUO' MUTARE SULLE SINGOLE PAGINE IN QUANTO VALORIZZATO CON L'ULTIMO VALORE SETTATO PRIMA DELLA CHIUSURA
      $this->SetFont('helvetica', '', 9);
      $ratio = round($w/$h);
      $x=42; $y=0;
      if ($ratio<1.55){ $x=0; $y=27; }
      $this->Image('@'.$cleanImg, 15, 5, $x, $y, '', $this->link);
      $this->Cell(50, 4);
      $this->Cell(108, 4, $this->intesta1, 0, 0, 'L',0,'',1);
      if ($this->n_page === 1) { // se viene passato a 1 stampo luogo_data di systema
        $this->Cell(30, 4, 'Pag. ' . $this->getGroupPageNo() . ' di ' . $this->getPageGroupAlias(), 0, 1, 'R', 0, '', 1);
      } elseif ($this->n_page === true) {  // pagina per esteso
        $this->Cell(30, 4, 'Pagina ' . $this->getGroupPageNo() . ' di ' . $this->getPageGroupAlias(), 0, 1, 'R','',1);
      } elseif (is_array($this->n_page) and isset($this->n_page['year'])) {  // se è un array contenente l'anno
        $page = $this->getGroupPageNo() + $this->n_page['ini_page'] - 1;
        $this->Cell(30, 4, $this->n_page['year'] . '/' . $page, 0, 1, 'R', 0, '', 1);
      } elseif (is_string($this->n_page)) {  // opp. uso quello passato
        $this->Cell(30, 4, $this->n_page, 0, 1, 'R', 0, '', 1);
      } else {  // altrimenti genero solo lo spazio vuoto
        $this->Cell(30, 4,'', 0, 1);
      }
      $this->Cell(50, 4);
      $this->Cell(130, 4, $this->intesta2, 0, 2, 'L');
      $this->Cell(130, 4, $this->intesta3, 0, 2, 'L');
      $this->Cell(95, 4, $this->intesta4, 0, 0, 'L');
      $this->Cell(42, 4, $this->luogo_data, 0, 1, 'R');

      // PARTE CON VALORI PRESI DALLO STATO DELLE SINGOLE PAGINE (VARIABILI)

      // 1. tabella su due righe ( label + value ) barra dei titoli
      $this->Cell(50,4);
      foreach ($barra_titolo as $i => $col) { // prima i label con sfondo colorato
        $this->Cell($col['width'], 4, $col['label'], 1, 0, $col['align']  ?? 'L',true,'',1);
      }
      $this->Cell(1, 4, '', 0, 1); // cella vuota per il ritorno a capo
      $this->Cell(50,4);
      foreach ($barra_titolo as $i => $col) { // e poi i valori sfondo bianco
        $this->Cell($col['width'], 4, $col['value'], 1, 0, $col['align']  ?? 'L',false,'',1);
      }
      $this->Cell(1, 4, '', 0, 1); // cella vuota per il ritorno a capo

      // 2. Titolo in un unico rigo senza sfondo
      $titolo = $this->statoPagine[$paginaCorrente]['titolo'] ?? $this->titoloCorrente;
      $this->SetXY(60,29);
      $this->SetFont('helvetica', 'B', 10);
      $this->Cell(150, 5, $titolo, 0, 1, 'L',0,'',1);

      if (empty($colonne)) { // se non ho l'intestazione delle colonne non disegno altro
        return;
      }
      $ultimoIndice = count($colonne) - 1;

      // 3. Riga barra dei riporti dalla pagina precedente
      if ($paginaCorrente > 1 && isset($this->statoPagine[$paginaCorrente - 1]['barra_riporti']) && count($this->statoPagine[$paginaCorrente - 1]['barra_riporti']) >= 1) {
        $barra_riporti = $this->statoPagine[$paginaCorrente - 1]['barra_riporti'];
        $this->SetFont('helvetica','',8);
        foreach ($barra_riporti as $br) {
          foreach ($br as $b) {
            $this->Cell($b['width'],4,$b['label'].' ', 1,0, $b['align'] ?? 'L',false);
          }
          $this->Cell(1,4,'',0,1);
        }
      } else {
        $this->Ln(4);
      }

      // 4. Intestazione colonne
      $this->SetFillColor(hexdec(substr($this->colore, 0, 2)), hexdec(substr($this->colore, 2, 2)), hexdec(substr($this->colore, 4, 2)));
      $this->SetFont('helvetica','',8);
      foreach ($colonne as $i => $col) {
        $ln = ($i === $ultimoIndice) ? 1 : 0;
        $this->Cell($col['width'], 4, $col['label'], 1, $ln, $col['align']  ?? 'L',true);
      }

    }
  }

  public function Footer() {
    $this->SetFillColor(hexdec(substr($this->colore, 0, 2)), hexdec(substr($this->colore, 2, 2)), hexdec(substr($this->colore, 4, 2)));
    if (isset($this->cover)) { // se viene passata la copertina
      unset($this->cover);
    } else {
      $this->SetFont('helvetica', '', 8);
      $this->MultiCell(188, 4, $this->intesta1 . ' ' . $this->intesta2 . ' ' . $this->intesta3 . ' ' . $this->intesta4, 0, 'C');
    }
  }

}

?>
