<?
if(!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED!==true)die();

$aMenuLinksExt = array();

if(CModule::IncludeModule('iblock'))
{
	$aMenuLinksExt = metplusBuildCatalogMenuLinks(metplusOldCatalogIblockId(), '/catalog1/');

	if(defined("BX_COMP_MANAGED_CACHE"))
		$GLOBALS["CACHE_MANAGER"]->RegisterTag("iblock_id_new");
}

$aMenuLinks = array_merge($aMenuLinks, $aMenuLinksExt);
?>
