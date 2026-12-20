<?php

/*
  --------------------------------------------------------------------------
  GAzie - Gestione Azienda
  Copyright (C) 2004-2022 - Antonio De Vincentiis Montesilvano (PE)
  (http://www.devincentiis.it)
  <http://gazie.sourceforge.net>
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
//*** ITALIAN LANGUAGE ***
//use setasign\Fpdi\Tcpdf\Fpdi;
//#[AllowDynamicProperties]
class Template extends TCPDF  {
//class Template extends Fpdi  {
public $docVars, $lang, $lang_transl, $gaz_path, $rigbro, $aliiva, $tesdoc, $testat, $pagame, $banapp, $banacc, $logo, $logo_level, $link,
       $intesta1, $intesta2, $intesta1bis, $intesta3, $intesta4, $codici, $sedelegale, $colore, $decimal_quantity, $decimal_price, $perbollo,
       $codice_partner, $descri_partner, $cod_univoco, $pec_cliente, $cliente1, $cliente2, $cliente3, $cliente4, $cliente4b, $cliente5,
       $clientetel, $agente, $status, $alloggio, $adult, $child, $checkinout, $extras, $clientSedeLegale, $pers_title, $fiscal_rapresentative,
       $c_Attenzione, $min, $ora, $day, $month, $year, $withoutPageGroup, $efattura, $descriptive_last_row, $descriptive_last_ddt,
       $layout_pos_logo_on_doc, $iban,$giorno, $mese, $anno, $nomemese, $sconto, $trasporto, $tipdoc, $show_artico_composit;
    function setVars(&$docVars, $Template = '') {
        $this->docVars = & $docVars;
        $this->gaz_path = '../../';
        $this->rigbro = $docVars->gTables['rigbro'];
        $this->aliiva = $docVars->gTables['aliiva'];
        $this->tesdoc = $docVars->tesdoc;
        $this->testat = $docVars->testat;
        $this->pagame = $docVars->pagame;
        $this->banapp = $docVars->banapp;
        $this->banacc = $docVars->banacc;
        $this->logo = $docVars->logo;
        $this->logo_level = $docVars->logo_level;
        $this->link = $docVars->link;
        $this->intesta1 = $docVars->intesta1;
        $this->intesta1bis = $docVars->intesta1bis;
        $this->intesta2 = $docVars->intesta2;
        $this->intesta3 = $docVars->intesta3 . $docVars->intesta4;
        $this->intesta4 = $docVars->codici;
        $this->sedelegale = $docVars->sedelegale;
        $this->colore = $docVars->colore;
        $this->decimal_quantity = $docVars->decimal_quantity;
        $this->decimal_price = $docVars->decimal_price;
        $this->perbollo = $docVars->perbollo;
        $this->codice_partner = $docVars->codice_partner;
        $this->descri_partner = $docVars->descri_partner;
        $this->cod_univoco = $docVars->cod_univoco;
        $this->pec_cliente = $docVars->pec_cliente;
        $this->cliente1 = $docVars->cliente1;
        $this->cliente2 = $docVars->cliente2;
        $this->cliente3 = $docVars->cliente3;
        $this->cliente4 = $docVars->cliente4;  // CAP, Città, Provincia
        $this->cliente4b = $docVars->cliente4b; // Nazione
        $this->cliente5 = $docVars->cliente5;  // P.IVA e C.F.
        $this->clientetel = $docVars->clientetel; // numeri di telefono
        $this->agente = $docVars->name_agente;
        $this->status = $docVars->status;
        $this->alloggio = $docVars->alloggio;
        $this->adult = $docVars->adult;
        $this->child = $docVars->child;
        $this->checkinout = $docVars->checkinout;
        $this->extras = $docVars->extras;
        /*
        if ( $docVars->destinazione == "" && isset($docVars->client['destin'])) {
            $this->destinazione = $docVars->client['destin'];
        } else {
            $this->destinazione = $docVars->destinazione;
        }
        */
        $this->clientSedeLegale = '';
        $this->pers_title = $docVars->pers_title;
        if (!empty($docVars->clientSedeLegale)) {
            foreach ($docVars->clientSedeLegale as $value) {
                $this->clientSedeLegale .= $value . ' ';
            }
        }
        $this->fiscal_rapresentative = $docVars->fiscal_rapresentative;
        $this->c_Attenzione = $docVars->c_Attenzione;
        $this->min = $docVars->min;
        $this->ora = $docVars->ora;
        $this->day = $docVars->day;
        $this->month = $docVars->month;
        $this->year = $docVars->year;
        $this->withoutPageGroup = $docVars->withoutPageGroup;
        $this->efattura = $docVars->efattura;
        $this->descriptive_last_row = $this->docVars->descriptive_last_row;
        $this->descriptive_last_ddt = $this->docVars->descriptive_last_ddt;

        //*+ DC - 16/01/2018
        $this->layout_pos_logo_on_doc = $this->docVars->layout_pos_logo_on_doc;
        //*- DC - 16/01/2018

		if ($this->tesdoc['tipdoc'] == 'AFA' || $this->tesdoc['tipdoc'] == 'AFT') {
			$this->iban = $docVars->iban;
		}
    }

    function Header() {
        if (isset($this->appendix)) { // se viene passato l'appendice
        } else {
            $this->SetFillColor(hexdec(substr($this->colore, 0, 2)), hexdec(substr($this->colore, 2, 2)), hexdec(substr($this->colore, 4, 2)));
            $this->SetFont('times', 'B', 14);

            //*+ DC - 16/01/2018
            //$this->Cell(130, 6, $this->intesta1, 0, 1, 'L');
            if ($this->layout_pos_logo_on_doc=='LEFT') {
                $this->SetXY(80,5);
                $this->Cell(130, 6, $this->intesta1, 0, 1, 'L');
                $this->SetXY(80,11);
            } else {
                $this->Cell(130, 6, $this->intesta1, 0, 1, 'L');
            }
            //*- DC - 16/01/2018

            $this->SetFont('helvetica', '', 8);
            $interlinea = 10;
            if (!empty($this->intesta1bis)) {
                $this->Cell(130, 3, $this->intesta1bis, 0, 2, 'L');
                $interlinea = 7;
            }
            $this->Cell(130, 3, $this->intesta2, 0, 2, 'L');
            $this->Cell(130, 3, $this->intesta3, 0, 2, 'L');
            if ( $this->sedelegale!="" ) {
              $this->Cell(130, 3, $this->intesta4, 0, 2, 'L');
              $this->Cell(130, 3, "SEDE LEGALE: ".$this->sedelegale, 0, 0, 'L');
            } else {
              $this->Cell(130, 3, $this->intesta4, 0, 0, 'L');
            }
            $im = imagecreatefromstring ( $this->logo );
            $ratio = round(imagesx($im)/imagesy($im),2);
            $x=60; $y=0;
            if ($ratio<1.71){ $x=0; $y=35; }
            if (imagesy($im)>150){
              $y=20;
            }
            //*+ DC - 16/01/2018
            //$this->Image('@' . $this->logo, 130, 5, $x, $y, '', $this->link);
            if ($this->layout_pos_logo_on_doc=='LEFT') {
              $this->Image('@' . $this->logo, 10, 7,  $x, $y, '', $this->link);
            } else {
              $this->Image('@' . $this->logo, 130, 5, $x, $y, '', $this->link);
            }
            //*- DC - 16/01/2018
            $this->Line(0, 93, 3, 93); //questa marca la linea d'aiuto per la piegatura del documento
            $this->Line(0, 143, 3, 143); //questa marca la linea d'aiuto per la foratura del documento
            $this->Ln($interlinea);
            if (!empty($this->efattura)){
              $this->SetFont('helvetica','B',9);
              $this->SetTextColor(255,0,0);
              $this->Cell(110,0,'Copia di cortesia del documento elettronico inviato al sistema di interscambio ('.$this->efattura.')',0,1,'L',0,'',1);
              $this->SetTextColor(0,0,0);
            }
            $this->SetFont('helvetica', '', 10);
            $this->Cell(95, 5, $this->tipdoc, 1, 1, 'L', 1, '', 1);// tipo documento es.: prenotazione n. etc
            $this->SetFillColor(200, 220, 255);
            $this->Cell(95, 5, "Adulti:".$this->adult." Minori:".$this->child, 1, 1, 'L', 1, '', 1);// Numero adulti e minori
            if ($this->tesdoc['tipdoc'] == 'NOP' || $this->withoutPageGroup) {
                $this->Cell(25, 3);
            } else {
                $this->Cell(25, 3, 'Pag. ' . $this->getGroupPageNo() . ' di ' . $this->getPageGroupAlias(), 0, 0, 'L');
            }
            $this->Ln(6);
            $interlinea = $this->GetY();
            $this->Ln(6);
            $this->SetFont('helvetica', '', 9);
            $this->SetY($interlinea - 16);
            $add_int=0;$extras="";

            $this->SetX(105);$this->Cell(93, 5, $this->alloggio, 1, 1, 'C', 0, '', 1);
            $this->SetX(105);$this->Cell(93, 5, $this->checkinout, 1, 1, 'C', 0, '', 1);
            $extraDes='';
            foreach ($this->extras as $extra){
              $extraDes .=$extra;
            }

            $add_int = ($add_int>2)?$add_int:0;
            if (strlen($extraDes)>2){
                $this->SetX(105);
                $this->Cell(93, 4, "Extra:".$extraDes, 1, 1, 'L', 0, '', 1);
              }
            if (!empty($this->agente)) {
              $this->SetXY(10, $interlinea +$add_int +5 );
              $this->Cell(90, 6, "TOUR OPERATOR: ".$this->agente, 1, 1, 'C', 0, '', 1);
            }
            if ($this->codice_partner > 0){
              $this->SetXY(30, $interlinea +$add_int - 6);
              $this->Cell(13, 4, $this->descri_partner, 'LT', 0, 'R', 0, '', 1);
              $this->Cell(62, 4, ': ' . $this->cliente5, 'TR', 1, 0, '', 1,1);//cod.fisc. cliente
              $this->Cell(20);
              $this->Cell(20, 4, ' cod.: ' . $this->codice_partner, 'LB', 0, 'L');// id codice cliente
              $to='';
              if (trim($this->cod_univoco)!=''){
                $to.=' Dest: '.$this->cod_univoco;
              }
              if (trim($this->pec_cliente)!=''){
                $to.=' Pec: '.$this->pec_cliente;
              }
              $this->Cell(55, 4,$to.' ' , 'BR', 0, 'L', 0, '', 1);
            }
            $this->SetXY(102, $interlinea +$add_int+ 6);
            $this->SetFont('helvetica', '', 10);
            if (!empty($this->cliente1 || !empty($this->cliente2))){ // Antonio Germani - se non c'è cliente evito di scrivere (serve per template scontrino)
                  $this->Cell(15, 5, $this->pers_title.' ', 0, 0, 'R');
                  $this->Cell(75, 5, $this->cliente1." ".$this->cliente2, 0, 1, 'L', 0, '', 1);
                  if (strlen($this->logo_level)>5){
                    $x=0;$y=15;
                    $this->Image('@' .$this->logo_level, 183, 45, $x, $y, 'png');
                  }
            } else {
              $this->Cell(15, 5,'', 0, 0, 'R');
              $this->Cell(75, 5,'', 0, 1, 'L', 0, '', 1);
            }
            $this->SetFont('helvetica', '', 10);
            $this->Cell(105);
            $this->Cell(75, 5, $this->cliente3, 0, 1, 'L', 0, '', 1);
            $this->Cell(105);
            $this->Cell(75, 5, $this->cliente4, 0, 1, 'L', 0, '', 1);
            if (!empty($this->clientetel)) {
                      $this->Cell(105);
                      $this->Cell(75, 5, "tel: ".$this->clientetel, 0, 1, 'L', 0, '', 1);
            }

            $this->SetFont('helvetica', '', 7);
            if (!empty($this->c_Attenzione)) {
                $this->SetFont('helvetica', '', 10);
                $this->Cell(105, 8, 'alla C.A.', 0, 0, 'R');
                $this->Cell(75, 8, $this->c_Attenzione, 0, 1, 'L', 0, '', 1);
            }
            if (!empty($this->status)) {
              switch ($this->status) {
                case "GENERATO":
                  $this->status = 'GENERATO da approvare';
                break;
                case "PENDING":
                  $this->status = 'IN ATTESA';
                break;
                case "CONFIRMED":
                  $this->status = 'CONFERMATO e APPROVATO';
                break;
                case "FROZEN":
                  $this->status = 'CONGELATO';
                break;
                case "ISSUE":
                  $this->status = 'PROBLEMI da risolvere';
                break;
                case "CANCELLED":
                  $this->status = 'CANCELLATO';
                break;
                case "QUOTE":
                  $this->status = 'PREVENTIVO - Verificare sempre la disponibilità prima di prenotare';
                break;
              }
              $this->Cell(90, 6, "STATO DELLA PRENOTAZIONE: ".$this->status, 1, 1, 'C', 1, '', 1);
            }
            $this->SetFont('helvetica', '', 7);
            if ($this->fiscal_rapresentative) {
                $this->Cell(115, 8, 'Rappresentante legale ', 0, 0, 'R');
                $this->Cell(75, 8, $this->fiscal_rapresentative['ragso1']." ".$this->fiscal_rapresentative['ragso2']." ".$this->fiscal_rapresentative['country'].$this->fiscal_rapresentative['pariva'], 0, 1, 'L', 0, '', 1);
            } elseif (!empty($this->clientSedeLegale)) {
                $this->Cell(115, 8, 'Sede Legale: ', 0, 0, 'R');
                $this->Cell(75, 8, $this->clientSedeLegale, 0, 1, 'L', 0, '', 1);
            } else {
                $this->Ln(4);
            }
        }
    }

}

?>
