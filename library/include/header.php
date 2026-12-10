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
if (!empty($_SESSION['theme']) && file_exists("../.." . $_SESSION['theme'] . "/header.php")) {
	include "../.." . $_SESSION['theme'] . "/header.php";
} else { // se non trovo il mio tema utilizzo il primo che incontro nella dir
	$theme=false;
	if ($handle = opendir("../../library/theme")) {
    while (false !== ($entry = readdir($handle))) {
			if ($entry === "." || $entry === "..") continue;
			if (is_dir("../../library/theme/".$entry)){
				//print $entry.'<br>';
				$theme=true;
				$_SESSION['theme']='/library/theme/'.$entry;
				include "../../library/theme/".$entry."/header.php";
				break;
			}
		}

    closedir($handle);
	}
	if(!$theme){
		echo "<p><br /><br />ERRORE: Non ho trovato un tema in 'library/theme' ! </p>";
	}
}

if ( isset($scriptname) && $script_uri != $_SESSION['prev_uri'] && $scriptname != 'admin.php' ) { // aggiorno le statistiche solo in caso di cambio script
  $result = gaz_dbi_dyn_query("*", $gTables['menu_usage'], "adminid='".$admin_aziend["user_name"]."' AND company_id='".$admin_aziend['company_id']."' AND link='".$mod_uri."'","adminid",0,1);
  $val = [];
  if (gaz_dbi_num_rows($result) == 0) {
    $val['transl_ref'] = get_transl_referer($mod_uri);
    $val['adminid'] = $admin_aziend["user_name"];
    $val['company_id'] = $admin_aziend['company_id'];
    $val['link'] = $mod_uri;
    $val['click'] = 1;
    $val['color'] = pastelColors();
    $val['last_use'] = date('Y-m-d H:i:s');
    gaz_dbi_table_insert('menu_usage', $val);
  } else {
    $usage = gaz_dbi_fetch_array($result);
    gaz_dbi_put_query($gTables['menu_usage'], "adminid='".$admin_aziend["user_name"]."' AND company_id='".$admin_aziend['company_id']."' AND link='".$mod_uri."'",'click',$usage['click']+1);
  }
}
?>
