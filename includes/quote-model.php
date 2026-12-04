<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('RGPD_QUOTE_BOOTSTRAP')){http_response_code(404);exit;}
/** Resolve only the installed, reviewed native proposal models. */
function rgpd_quote_pdf_model(string $issuer):string{
    $model=getDolGlobalString('PROPALE_ADDON_PDF','cyan');
    if($model==='cyan'&&in_array($issuer,['potager','prestadmin'],true))return $model;
    if($issuer==='potager'&&$model==='potagerdevis'&&is_readable(DOL_DOCUMENT_ROOT.'/custom/potagerfacture/core/modules/propale/doc/pdf_potagerdevis.modules.php'))return $model;
    throw new DomainException('unreviewed-proposal-model');
}
function rgpd_quote_specimen_model(string $issuer,$db){
    $name=rgpd_quote_pdf_model($issuer);
    $path=$name==='potagerdevis'?DOL_DOCUMENT_ROOT.'/custom/potagerfacture/core/modules/propale/doc/pdf_potagerdevis.modules.php':DOL_DOCUMENT_ROOT.'/core/modules/propale/doc/pdf_cyan.modules.php';
    require_once $path;
    $class='pdf_'.$name;
    return new $class($db);
}
