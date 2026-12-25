<?php
/*
	  --------------------------------------------------------------------------
	  GAzie - Gestione Azienda
	  Copyright (C) 2004-present - Antonio De Vincentiis Montesilvano (PE)
	  (https://www.devincentiis.it)
	  <https://gazie.sourceforge.net>
	  --------------------------------------------------------------------------
	  Vacation Rental è un modulo creato per GAzie da Antonio Germani, Massignano AP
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
//upgrade database per il modulo CAMP - registro di campagna
$dbname = constant("Database");
global $table_prefix;

// da qui in poi iserire le query che saranno eseguite su ogni azienda con il modulo attivo

/*  >>> esempio di come vanno impostate le query il numero [147] rappresenta la versione dell'update di GAzie
$upgrade_db[147][]="ALTER TABLE ".$table_prefix."_XXXrental_discounts ADD `test2` TINYINT(2) NOT NULL DEFAULT '0' COMMENT 'test update 2';";
*/

$upgrade_db[148][]="ALTER TABLE ".$table_prefix."_camp_fitofarmaci ADD INDEX(`PRODOTTO`);";
$upgrade_db[155][]="ALTER TABLE `".$table_prefix."_camp_uso_fitofarmaci` CHANGE `dose` `dose` DECIMAL(8,3) NOT NULL COMMENT 'unità di misura / ha'; ";
$upgrade_db[155][]="ALTER TABLE `".$table_prefix."_camp_uso_fitofarmaci` ADD `dose_hl` DECIMAL(8,3) NOT NULL COMMENT 'unità di misura / hl' AFTER `dose`; ";
$upgrade_db[160][]="ALTER TABLE `".$table_prefix."_XXXcamp_mov_sian` ADD `tesdoc` INT(11) NULL DEFAULT NULL COMMENT 'Riferimento al documento giustificativo quando si tratta di un movimento di magazzino creato manualmente' AFTER `id_movmag`";
$upgrade_db[164][]="INSERT INTO `".$table_prefix."_XXXcompany_config` (`id`, `lang_id`, `description`, `var`, `val`) VALUES (NULL, '1', 'Webservice SIAN username', 'ws_sian_username', NULL), (NULL, '1', 'Webservice SIAN password', 'ws_sian_password', NULL);";
$upgrade_db[164][]="INSERT INTO `".$table_prefix."_XXXcompany_config` (`id`, `lang_id`, `description`, `var`, `val`) VALUES (NULL, '1', 'Webservice SIAN CUAA identificativo azienda', 'ws_sian_cuaa', NULL);";
$upgrade_db[164][]= "CREATE TABLE `".$table_prefix."_XXXsian_file_esiti` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,`codice_file` VARCHAR(100) NOT NULL,`stato_sian` VARCHAR(40) DEFAULT NULL,`esiti_json` LONGTEXT DEFAULT NULL,`data_interrogazione` DATETIME DEFAULT NULL,`elaborato` TINYINT(1) NOT NULL DEFAULT 0, `ultimo_errore` TEXT DEFAULT NULL, PRIMARY KEY (`id`), UNIQUE KEY `uk_codice_file` (`codice_file`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
$upgrade_db[164][]="ALTER TABLE `".$table_prefix."_XXXsian_file_esiti` ADD COLUMN `canale_invio` VARCHAR(3) DEFAULT NULL AFTER `codice_file`, ADD COLUMN `data_scelta_canale` DATETIME DEFAULT NULL AFTER `canale_invio`, ADD COLUMN `id_richiesta` VARCHAR(150) DEFAULT NULL AFTER `data_scelta_canale`, ADD COLUMN `data_invio` DATETIME DEFAULT NULL AFTER `id_richiesta`, ADD COLUMN `risposta_invio_json` LONGTEXT DEFAULT NULL AFTER `data_invio`, ADD UNIQUE KEY `uq_sian_id_richiesta` (`id_richiesta`), ADD KEY `idx_sian_canale_elaborato` (`canale_invio`, `elaborato`);";
?>
