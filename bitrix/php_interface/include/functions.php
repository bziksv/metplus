<?php

if (!defined('METPLUS_CATALOG_IBLOCK_ID')) {
    define('METPLUS_CATALOG_IBLOCK_ID', 38);
}

if (!defined('METPLUS_OLD_CATALOG_IBLOCK_ID')) {
    define('METPLUS_OLD_CATALOG_IBLOCK_ID', 36);
}

if (!defined('METPLUS_LEGACY_1C_IBLOCK_ID')) {
    define('METPLUS_LEGACY_1C_IBLOCK_ID', 28);
}

function metplusCatalogIblockId()
{
    return (int)METPLUS_CATALOG_IBLOCK_ID;
}

function metplusOldCatalogIblockId()
{
    return (int)METPLUS_OLD_CATALOG_IBLOCK_ID;
}

function metplusCatalogCurPage($page = null)
{
    if ($page !== null) {
        return (string)$page;
    }

    global $APPLICATION;
    if (is_object($APPLICATION)) {
        return (string)$APPLICATION->GetCurPage(false);
    }

    return (string)($_SERVER['REQUEST_URI'] ?? '');
}

function metplusIsOldCatalogPath($page = null)
{
    return strpos(metplusCatalogCurPage($page), '/catalog1/') === 0;
}

function metplusIsCatalogPath($page = null)
{
    $page = metplusCatalogCurPage($page);

    return strpos($page, '/catalog/') === 0 || strpos($page, '/catalog1/') === 0;
}

function metplusActiveCatalogIblockId()
{
    return metplusIsOldCatalogPath() ? metplusOldCatalogIblockId() : metplusCatalogIblockId();
}

function metplusActiveCatalogFolder()
{
    return metplusIsOldCatalogPath() ? '/catalog1/' : '/catalog/';
}

function metplusIsLegacyCatalogIblock($iblockId)
{
    return (int)$iblockId === (int)METPLUS_LEGACY_1C_IBLOCK_ID;
}

function metplusParseLegacyNumber($value)
{
    $normalized = str_replace(',', '.', trim((string)$value));
    if ($normalized === '') {
        return 0.0;
    }

    if (preg_match('/-?\d+(?:\.\d+)?/', $normalized, $match)) {
        return (float)$match[0];
    }

    return 0.0;
}

function metplusBuildCatalogMenuLinks($catalogIblockId, $folder)
{
    $catalogIblockId = (int)$catalogIblockId;
    $folder = '/' . trim((string)$folder, '/') . '/';
    $links = [];

    if ($catalogIblockId <= 0 || !CModule::IncludeModule('iblock')) {
        return $links;
    }

    $arIBlock = CIBlock::GetArrayByID($catalogIblockId);
    if (!is_array($arIBlock) || $arIBlock['ACTIVE'] !== 'Y') {
        return $links;
    }

    if (defined('BX_COMP_MANAGED_CACHE')) {
        $GLOBALS['CACHE_MANAGER']->RegisterTag('iblock_id_' . $catalogIblockId);
    }

    global $APPLICATION;
    $links = $APPLICATION->IncludeComponent('prime:menu.sections', 'bootstrap_v4', [
        'IS_SEF' => 'Y',
        'SEF_BASE_URL' => '',
        'SECTION_PAGE_URL' => '#SITE_DIR#' . ltrim($folder, '/') . '#SECTION_CODE#/',
        'DETAIL_PAGE_URL' => '#SITE_DIR#' . ltrim($folder, '/') . '#SECTION_CODE#/#ELEMENT_CODE#/',
        'IBLOCK_TYPE' => $arIBlock['IBLOCK_TYPE_ID'],
        'IBLOCK_ID' => $catalogIblockId,
        'DEPTH_LEVEL' => '3',
        'CACHE_TYPE' => 'N',
    ], false, ['HIDE_ICONS' => 'Y']);

    return is_array($links) ? $links : [];
}

function metplusCatalogPropertyAlias($code)
{
    static $map = [
        'TOLKO_SHT' => '_3_PRODAZHA_TOLKO_SHTUKI',
        'TOLKO_SHT_I_0_5_SHT' => '_4_PRODAZHA_TOLKO_SHT_I_0_5_SHT',
        'KRATNO_1M_BEZ_NATSENKI' => '_1_PRODAZHA_KRATNO_1M_BEZ_NATSENKI',
        'SHT_M_VES_OT500_KG' => '_6_PRODAZHA_SHT_M_VES_OT500_KG',
        'SHT_M_VES_OT_1000_KG' => '_5_PRODAZHA_SHT_M_VES_OT_1000_KG',
        'LIST_KRATNO_1_5M' => '_2_PRODAZHA_LIST_KRATNO_1_5M',
    ];

    return $map[$code] ?? null;
}

function metplusIsInternalCatalogSectionName($name)
{
    $name = trim((string)$name);

    return $name !== '' && mb_substr($name, 0, 1) === '_';
}

function metplusFilterPublicCatalogSections(array $sections)
{
    $hidden = [];
    $out = [];

    foreach ($sections as $section) {
        $id = (int)($section['ID'] ?? 0);
        $parentId = (int)($section['IBLOCK_SECTION_ID'] ?? 0);
        $name = (string)($section['~NAME'] ?? $section['NAME'] ?? '');
        $isHidden = metplusIsInternalCatalogSectionName($name) || ($parentId > 0 && isset($hidden[$parentId]));

        if ($isHidden) {
            if ($id > 0) {
                $hidden[$id] = true;
            }
            continue;
        }

        if (!empty($section['SUB_SECTION']) && is_array($section['SUB_SECTION'])) {
            $section['SUB_SECTION'] = array_values(array_filter(
                $section['SUB_SECTION'],
                static function ($sub) {
                    $subName = (string)($sub['~NAME'] ?? $sub['NAME'] ?? '');
                    return !metplusIsInternalCatalogSectionName($subName);
                }
            ));
        }

        $out[] = $section;
    }

    return $out;
}

function getProp($ID_BLOCK, $ID, $CODE)
{
    if (CModule::IncludeModule('iblock')) {
        $codes = [$CODE];
        $alias = metplusCatalogPropertyAlias($CODE);
        if ($alias) {
            $codes[] = $alias;
        }

        $iblockIds = [(int)$ID_BLOCK];
        $element = CIBlockElement::GetByID($ID)->Fetch();
        if ($element && (int)$element['IBLOCK_ID'] > 0 && (int)$element['IBLOCK_ID'] !== (int)$ID_BLOCK) {
            $iblockIds[] = (int)$element['IBLOCK_ID'];
        }

        foreach ($iblockIds as $iblockId) {
            foreach ($codes as $propCode) {
                $db_props = CIBlockElement::GetProperty($iblockId, $ID, array("sort" => "asc"), array("CODE" => $propCode));
                if ($ar_props = $db_props->Fetch()) {
                    if ($ar_props['VALUE'] !== null && $ar_props['VALUE'] !== '') {
                        return $ar_props;
                    }
                }
            }
        }
    }
}

/**
 * В каталоге и поиске показываем только товары с «Отражать в прайсе» = Да.
 * «Да,» и «Ла» — опечатки, которые реально приходят из 1С; сравнение в MySQL без учёта регистра.
 */
function metplusCatalogPriceListFilter()
{
    return ['PROPERTY_OTRAZHAT_V_PRAYSE' => ['Да', 'Да,', 'Ла', 'Yes', 'Y']];
}

function getPropVal($ID_BLOCK, $ID, $CODE)
{
    if ($ar_props = getProp($ID_BLOCK, $ID, $CODE)) {
        return $ar_props['VALUE'];
    }

    return null;
}

function getCoefficientProduct($ID_BLOCK, $ID)
{
    $coefficient = floatval(getPropVal($ID_BLOCK, $ID, 'KOEFFITSENT_RASCHET'));
    if ($coefficient > 0 || !metplusIsLegacyCatalogIblock($ID_BLOCK)) {
        return $coefficient;
    }

    return metplusParseLegacyNumber(getPropVal($ID_BLOCK, $ID, '_3_VESPMSAYT'));
}

/**
 * Коэффициент для цены/веса: пустой из 1С → 1 (как в getWeightCalcFactor).
 */
function getCoefficientProductForCalc($ID_BLOCK, $ID)
{
    $coefficient = getCoefficientProduct($ID_BLOCK, $ID);

    return $coefficient > 0 ? $coefficient : 1.0;
}

/**
 * ID типа цен «1-1000» (базовая из 1С).
 */
function getBaseCatalogPriceTypeId()
{
    return 16;
}

/**
 * Цена «1-1000» без коэффициента, ₽/кг из 1С.
 */
function getProductBasePricePerKg($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    $productId = (int)$productId;
    if ($productId <= 0) {
        return null;
    }

    $baseRow = function_exists('fetchCatalogPriceRow')
        ? fetchCatalogPriceRow($productId, getBaseCatalogPriceTypeId())
        : null;

    if (!$baseRow) {
        return null;
    }

    $basePrice = (float)($baseRow['PRICE'] ?? 0);

    return $basePrice > 0 ? round($basePrice, 2) : null;
}

/**
 * Цена за метр = цена 1-1000 × Коэффициент_Расчет.
 */
function getProductPricePerMeterCalc($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    $basePrice = getProductBasePricePerKg($productId, $iblockId);
    if ($basePrice === null) {
        return null;
    }

    $coefficient = (float)getCoefficientProduct($iblockId, $productId);
    if ($coefficient <= 0) {
        $coefficient = 1.0;
    }

    return round($basePrice * $coefficient, 2);
}

/**
 * Цена за кг для витрины:
 * — «_5/_6 шт, м, вес»: цена 1-1000 (как в таблице продажи);
 * — остальные: 1-1000 × Коэффициент_Расчет.
 */
function getProductPricePerKg($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    if (metplusIsLegacyCatalogIblock($iblockId) || productHasShtMVesSale($productId, $iblockId)) {
        return getProductBasePricePerKg($productId, $iblockId);
    }

    return getProductPricePerMeterCalc($productId, $iblockId);
}

function formatProductPricePerKg($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    $price = getProductPricePerKg($productId, $iblockId);
    if ($price === null) {
        return '—';
    }

    if (class_exists('CCurrencyLang')) {
        return CCurrencyLang::CurrencyFormat($price, 'RUB', true);
    }

    return number_format($price, 2, '.', ' ') . ' руб.';
}

function getLengthProduct($ID_BLOCK, $ID)
{
    $length = floatval(getPropVal($ID_BLOCK, $ID, 'DLINA_RASCHET'));
    if ($length > 0 || !metplusIsLegacyCatalogIblock($ID_BLOCK)) {
        return $length;
    }

    $length = metplusParseLegacyNumber(getPropVal($ID_BLOCK, $ID, '_8_SHT'));
    if ($length > 0) {
        return $length;
    }

    return metplusParseLegacyNumber(getPropVal($ID_BLOCK, $ID, '_4_DLINYSAYT'));
}

/**
 * Число для расчёта веса: пустое/нет значения → 1.
 */
function getWeightCalcFactor($value)
{
    if ($value === null || $value === '') {
        return 1.0;
    }

    $normalized = str_replace(',', '.', trim((string)$value));
    if ($normalized === '' || !is_numeric($normalized)) {
        return 1.0;
    }

    $number = (float)$normalized;

    return $number == 0.0 ? 1.0 : $number;
}

/**
 * Вес одной штуки, кг = Коэффициент_Расчет × Ширина_Расчет × Длина_Расчет
 * (нет значения → 1).
 */
function getProductPieceWeightKg($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    if (metplusIsLegacyCatalogIblock($iblockId)) {
        $weightPerMeter = metplusParseLegacyNumber(getPropVal($iblockId, $productId, '_3_VESPMSAYT'));
        $length = getLengthProduct($iblockId, $productId);
        if ($weightPerMeter > 0 && $length > 0) {
            return round($weightPerMeter * $length, 6);
        }
    }

    $coeff = getWeightCalcFactor(getPropVal($iblockId, $productId, 'KOEFFITSENT_RASCHET'));
    $width = getWeightCalcFactor(getPropVal($iblockId, $productId, 'SHIRINA_RASCHET'));
    $length = getWeightCalcFactor(getPropVal($iblockId, $productId, 'DLINA_RASCHET'));

    return round($coeff * $width * $length, 6);
}

/**
 * Вес погонного метра, кг/м = вес штуки / длина.
 */
function getProductWeightPerMeterKg($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    if (metplusIsLegacyCatalogIblock($iblockId)) {
        $weightPerMeter = metplusParseLegacyNumber(getPropVal($iblockId, $productId, '_3_VESPMSAYT'));
        if ($weightPerMeter > 0) {
            return round($weightPerMeter, 6);
        }
    }

    $pieceWeight = getProductPieceWeightKg($productId, $iblockId);
    $length = getWeightCalcFactor(getPropVal($iblockId, $productId, 'DLINA_RASCHET'));

    if ($length <= 0) {
        return $pieceWeight;
    }

    return round($pieceWeight / $length, 6);
}

function isCustomPrice($ID_BLOCK, $ID)
{
    // Длина есть + база 1-1000 → считаем ₽/м даже без KOEFF (тогда KOEFF=1)
    if (getLengthProduct($ID_BLOCK, $ID) <= 0) {
        return false;
    }

    if (getCoefficientProduct($ID_BLOCK, $ID) > 0) {
        return true;
    }

    if (!CModule::IncludeModule('catalog')) {
        return false;
    }

    $base = CPrice::GetList([], [
        'PRODUCT_ID' => (int)$ID,
        'CATALOG_GROUP_ID' => getBaseCatalogPriceTypeId(),
    ])->Fetch();

    return $base && (float)$base['PRICE'] > 0;
}

/**
 * Возвращает путь к WebP-версии картинки (кеш в /upload/webp_cache/).
 * Если конвертация невозможна — исходный SRC.
 */
function getImageWebpSrc($src, $quality = 82)
{
    $src = trim((string)$src);
    if ($src === '') {
        return '';
    }

    if (preg_match('/\.webp$/i', $src)) {
        return $src;
    }

    if (!function_exists('imagewebp')) {
        return $src;
    }

    $docRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    if ($docRoot === '' || $src[0] !== '/') {
        return $src;
    }

    $absSource = $docRoot . $src;
    if (!is_file($absSource) || !is_readable($absSource)) {
        return $src;
    }

    $sourceMtime = (int)@filemtime($absSource);
    $sourceSize = (int)@filesize($absSource);
    $hash = md5($src . '|' . $sourceMtime . '|' . $sourceSize);
    $webpRel = '/upload/webp_cache/' . substr($hash, 0, 2) . '/' . substr($hash, 2, 2) . '/' . $hash . '.webp';
    $absWebp = $docRoot . $webpRel;

    if (is_file($absWebp) && (int)@filemtime($absWebp) >= $sourceMtime) {
        return $webpRel;
    }

    $info = @getimagesize($absSource);
    if (!$info || empty($info[2])) {
        return $src;
    }

    switch ((int)$info[2]) {
        case IMAGETYPE_JPEG:
            $image = @imagecreatefromjpeg($absSource);
            break;
        case IMAGETYPE_PNG:
            $image = @imagecreatefrompng($absSource);
            break;
        case IMAGETYPE_GIF:
            $image = @imagecreatefromgif($absSource);
            break;
        default:
            return $src;
    }

    if (!$image) {
        return $src;
    }

    if (function_exists('imagepalettetotruecolor')) {
        @imagepalettetotruecolor($image);
    }

    if (function_exists('imagealphablending')) {
        imagealphablending($image, true);
        imagesavealpha($image, true);
    }

    $dir = dirname($absWebp);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        imagedestroy($image);
        return $src;
    }

    $tmpWebp = $absWebp . '.tmp.' . getmypid();
    $ok = @imagewebp($image, $tmpWebp, (int)$quality);
    imagedestroy($image);

    if (!$ok || !is_file($tmpWebp)) {
        @unlink($tmpWebp);
        return $src;
    }

    if (!@rename($tmpWebp, $absWebp)) {
        @unlink($tmpWebp);
        return $src;
    }

    @chmod($absWebp, 0664);

    return $webpRel;
}

/**
 * Разрешает заказ товара каталога при нулевом остатке (B2B: заказ под поставку).
 * Всегда отключает учёт остатка — AVAILABLE=Y сам по себе не снимает QUANTITY_TRACE=D/Y.
 */
function ensureCatalogProductOrderable($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    $productId = (int)$productId;
    $iblockId = (int)$iblockId;

    if ($productId <= 0 || !CModule::IncludeModule('catalog') || !CModule::IncludeModule('iblock')) {
        return false;
    }

    $element = CIBlockElement::GetList(
        [],
        ['ID' => $productId, 'IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y'],
        false,
        false,
        ['ID']
    )->Fetch();

    if (!$element) {
        return false;
    }

    $product = CCatalogProduct::GetByID($productId);
    if (!$product) {
        return false;
    }

    $trace = (string)($product['QUANTITY_TRACE'] ?? 'N');
    $canBuyZero = (string)($product['CAN_BUY_ZERO'] ?? 'N');
    $available = (string)($product['AVAILABLE'] ?? 'N');

    if ($trace === 'N' && $canBuyZero === 'Y' && $available === 'Y') {
        return true;
    }

    return (bool)CCatalogProduct::Update($productId, [
        'QUANTITY_TRACE' => 'N',
        'CAN_BUY_ZERO' => 'Y',
        'AVAILABLE' => 'Y',
    ]);
}

/**
 * @param $ID
 * @return array
 */
function getProductCuttingServices($ID)
{
    $props = [];
    $codes = ['REZKA_GAZ_RASCHET', 'REZKA_ABRAZIV_RASCHET'];

    if (!CModule::IncludeModule('iblock')) {
        return [];
    }

    $res = CIBlockElement::GetByID($ID);
    if($ar_res = $res->GetNext()) {
        foreach ($codes as $code) {
            $prop = getProp($ar_res['IBLOCK_ID'], $ID, $code);
            if (!empty($prop['CODE'])) {
                $props[] = $prop;
            }
        }
    }

    return $props;
}

/**
 * Человекочитаемое название типа резки по коду свойства.
 */
function getCuttingServiceHumanName($code, $fallback = '')
{
    $map = [
        'REZKA_GAZ_RASCHET' => 'Газовая резка',
        'REZKA_ABRAZIV_RASCHET' => 'Абразивная резка',
    ];

    $code = (string)$code;
    if (isset($map[$code])) {
        return $map[$code];
    }

    $fallback = trim((string)$fallback);
    if ($fallback !== '') {
        $fallback = str_replace(['_', 'Расчет', 'расчет'], [' ', '', ''], $fallback);
        $fallback = preg_replace('/\s+/u', ' ', $fallback);
        return trim($fallback) !== '' ? trim($fallback) : $code;
    }

    return $code;
}

function isSquareMeterSection($sectionCode)
{
    return in_array((string)$sectionCode, [
        'list_g_k',
        'list_goryachekatannyy',
        'list_otsinkovannyy',
        'list_pvl',
        'list_kholodnokatannyy',
    ], true);
}

function shouldShowPlusPriceColumn($sectionCode)
{
    // Колонку «₽/м² +10%» в каталоге не показываем (+10% только в корзине при резке/неполной)
    return false;
}

function isWeightSection($sectionCode)
{
    // колонка «Вес, кг» показывается во всех разделах каталога
    return true;
}

/** Показывать ли колонку «₽ / кг» / «₽ / тонна» в таблице раздела. */
function shouldShowPricePerKgColumn($sectionCode)
{
    // Сетка: цена за кг не нужна (в картах считают по м / шт)
    return !in_array((string)$sectionCode, ['setka_svarnaya', 'setka', 'setka_v_kartakh', 'setka_rabitsa'], true);
}

/** Разделы, где колонку «₽ / кг» показываем как «₽ / тонна» = цена «1-1000» × 1000. */
function isPricePerTonSection($sectionCode)
{
    return in_array((string)$sectionCode, ['stal_armaturnaya_a3', 'stal_kruglaya'], true);
}

/**
 * Цена за тонну для отображения = цена типа «1-1000» × 1000 (без KOEFF).
 */
function getProductPricePerTonDisplay($productId)
{
    $productId = (int)$productId;
    if ($productId <= 0 || !function_exists('fetchCatalogPriceRow')) {
        return null;
    }

    $baseRow = fetchCatalogPriceRow($productId, getBaseCatalogPriceTypeId());
    if (!$baseRow) {
        return null;
    }

    $basePrice = (float)($baseRow['PRICE'] ?? 0);
    if ($basePrice <= 0) {
        return null;
    }

    return round($basePrice * 1000, 2);
}

/** Разделы без Длина_Расчет (мотки, электроды) — «₽ / шт» вместо «₽ / м». */
function isPricePerPieceSection($sectionCode)
{
    return in_array((string)$sectionCode, ['provoloka_motok', 'elektrody'], true);
}

function isOnlyPiecesProduct($value)
{
    if ($value === null || $value === '') {
        return false;
    }

    $normalized = mb_strtolower(trim((string)$value));

    return in_array($normalized, ['да', 'y', 'yes', '1', 'true'], true);
}

/**
 * «_7 Поштучный товар, не режем» — в корзине нет мастера резки.
 * «_3 Только штуки» резку больше не блокирует.
 */
function isPieceProductNoCutting($value)
{
    return isOnlyPiecesProduct($value);
}

function productForbidsBasketCutting($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    return isPieceProductNoCutting(
        getPropVal($iblockId, (int)$productId, '_7_POSHTUCHNYY_TOVAR_NE_REZHEM')
    );
}

/**
 * «ТОЛЬКО ШТ»: количество в метрах → кратно длине одной штуки.
 * Штуки всегда вверх (58.48 → 59).
 */
function snapOnlyPiecesValue($pieces)
{
    $pieces = (float)$pieces;
    if ($pieces <= 0) {
        return 1;
    }

    if (abs($pieces - round($pieces)) < 1e-6) {
        return max(1, (int)round($pieces));
    }

    return max(1, (int)ceil($pieces));
}

function snapOnlyPiecesMetersQuantity($metersQty, $lengthPerPiece)
{
    $metersQty = (float)$metersQty;
    $lengthPerPiece = (float)$lengthPerPiece;

    if ($lengthPerPiece <= 0) {
        return (float)snapOnlyPiecesValue($metersQty);
    }

    $pieces = snapOnlyPiecesValue($metersQty / $lengthPerPiece);

    return round($pieces * $lengthPerPiece, 5);
}

/**
 * «Только шт и 0,5 шт»: штуки кратно 0,5 (0.5, 1, 1.5, 2…).
 */
function snapHalfPiecesValue($pieces)
{
    $pieces = (float)$pieces;
    if ($pieces < 0.5) {
        return 0.5;
    }

    // Не кратно 0,5 — всегда вверх (3.7 → 4, 3.1 → 3.5)
    $steps = $pieces * 2;
    $nearest = round($steps);
    if (abs($steps - $nearest) < 1e-6) {
        return max(0.5, $nearest / 2);
    }

    return max(0.5, ceil($steps) / 2);
}

/**
 * «Только шт и 0,5 шт»: метры → кратно 0,5 × Длина_Расчет.
 */
function snapHalfPiecesMetersQuantity($metersQty, $lengthPerPiece)
{
    $metersQty = (float)$metersQty;
    $lengthPerPiece = (float)$lengthPerPiece;

    if ($lengthPerPiece <= 0) {
        return snapHalfPiecesValue($metersQty);
    }

    $pieces = snapHalfPiecesValue($metersQty / $lengthPerPiece);

    return round($pieces * $lengthPerPiece, 5);
}

/**
 * «_5/_6»: метры кратно длине штуки, минимум 1 шт.
 */
function snapWholePieceMetersQuantity($metersQty, $lengthPerPiece)
{
    $metersQty = (float)$metersQty;
    $lengthPerPiece = (float)$lengthPerPiece;

    if ($lengthPerPiece <= 0) {
        return max(1, round($metersQty));
    }

    $pieces = max(1, (int)round($metersQty / $lengthPerPiece));

    return round($pieces * $lengthPerPiece, 5);
}

function isHalfPiecesProduct($value)
{
    return isOnlyPiecesProduct($value);
}

/**
 * Свойство «Кратно 1м без наценки» (KRATNO_1M_BEZ_NATSENKI):
 * заказ кратно 1 м длины, без +10% за неполную/сложную резку — только оплата резов.
 */
function isKratno1mBezNatsenkiProduct($value)
{
    return isOnlyPiecesProduct($value);
}

function productHasKratno1mBezNatsenki($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    return isKratno1mBezNatsenkiProduct(getPropVal($iblockId, $productId, 'KRATNO_1M_BEZ_NATSENKI'));
}

/**
 * Шаг наценки +20% для труб/арматуры без флага «0,5 шт»:
 * кратно полной штуке (Длина_Расчет). Иначе вся позиция +20%.
 */
function getPipeMeterSurchargeStepMeters($lengthPerPiece)
{
    $length = (float)$lengthPerPiece;

    return $length > 0 ? $length : 1.0;
}

function productAllowsFreeMeterCutting($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    if (isSheetProduct(getPropVal($iblockId, $productId, 'SHIRINA_RASCHET'))) {
        return false;
    }

    if (isHalfPiecesProduct(getPropVal($iblockId, $productId, 'TOLKO_SHT_I_0_5_SHT'))) {
        return true;
    }

    // «Кратно 1м без наценки» — без +20% за некратный метраж
    if (productHasKratno1mBezNatsenki($productId, $iblockId)) {
        return true;
    }

    // «_5/_6 шт, м, вес» — группа круг/арматура/квадрат/шестигранник, без +20%
    return productHasShtMVesSale($productId, $iblockId);
}

function getIncompletePieceFraction($quantity, $lengthPerPiece)
{
    $lengthPerPiece = (float)$lengthPerPiece;
    if ($lengthPerPiece <= 0) {
        return 0;
    }

    $piecesExact = (float)$quantity / $lengthPerPiece;

    return max(0, $piecesExact - floor($piecesExact + 1e-9));
}

function hasIncompletePieceCut($quantity, $lengthPerPiece)
{
    return getIncompletePieceFraction($quantity, $lengthPerPiece) > 0.0001;
}

/**
 * Делит метраж: база (целые шаги) + кусок (остаток под наценку).
 */
function splitQuantityForPieceSurcharge($quantity, $stepMeters)
{
    $step = (float)$stepMeters;
    $qty = (float)$quantity;

    if ($step <= 0 || $qty <= 0) {
        return [
            'base_meters' => max(0, $qty),
            'surcharge_meters' => 0.0,
            'base_steps' => 0,
        ];
    }

    $steps = (int)floor(($qty / $step) + 1e-9);
    $baseMeters = round($steps * $step, 6);
    $surchargeMeters = round(max(0, $qty - $baseMeters), 6);

    if ($surchargeMeters <= 0.0001) {
        $surchargeMeters = 0.0;
        $baseMeters = $qty;
    }

    return [
        'base_meters' => $baseMeters,
        'surcharge_meters' => $surchargeMeters,
        'base_steps' => $steps,
    ];
}

/**
 * Средневзвешенная цена за метр: наценка только на кусок.
 */
function blendMeterPriceWithPieceSurcharge($basePrice, $surchargePrice, $baseMeters, $surchargeMeters)
{
    $basePrice = (float)$basePrice;
    $surchargePrice = (float)$surchargePrice;
    $baseMeters = (float)$baseMeters;
    $surchargeMeters = (float)$surchargeMeters;
    $total = $baseMeters + $surchargeMeters;

    if ($total <= 0) {
        return $basePrice;
    }

    if ($surchargeMeters <= 0.0001) {
        return round($basePrice, 2);
    }

    if ($baseMeters <= 0.0001) {
        return round($surchargePrice, 2);
    }

    return round((($baseMeters * $basePrice) + ($surchargeMeters * $surchargePrice)) / $total, 2);
}

function formatIncompletePieceFraction($fraction)
{
    $fraction = (float)$fraction;
    if ($fraction <= 0) {
        return '0';
    }

    if (abs($fraction - round($fraction)) < 0.01) {
        return (string)(int)round($fraction);
    }

    return formatBasketQtyNumber($fraction, 2);
}

function getIncompletePieceCutNotice($fraction, $cutPrice = 0)
{
    $fracText = formatIncompletePieceFraction($fraction);
    if ((float)$cutPrice > 0) {
        return 'Неполная ' . $fracText . ' шт — 1 рез ('
            . number_format((float)$cutPrice, 0, '.', ' ') . ' ₽)';
    }

    return 'Неполная ' . $fracText . ' шт — 1 рез';
}

function getFreeCuttingTipText()
{
    return 'Кратно 0,5 шт. в заказе (0,5 / 1 / 1,5 / 2…).';
}

function getKratno1mBezNatsenkiTipText()
{
    return 'Кратно 1 м в заказе. Без наценки +20% за некратный метраж.';
}

function getKratno1mBezNatsenkiLegendText()
{
    return 'Кратно 1 м · без наценки +20%';
}

function getHalfPiecesOrderBadgeLabel()
{
    return '0,5';
}

function isSheetProduct($width)
{
    return floatval($width) > 0;
}

/**
 * Ширина листа для расчёта, м (0 = не лист).
 */
function getProductSheetWidthMeters($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    $width = floatval(getPropVal($iblockId, (int)$productId, 'SHIRINA_RASCHET'));

    return isSheetProduct($width) ? $width : 0.0;
}

/**
 * В каталоге для листов тип 17 = ₽/м² (кг × коэфф.).
 * В корзине QUANTITY хранится в погонных метрах длины → для Bitrix нужна ₽/пог.м = ₽/м² × ширина.
 */
function catalogSheetPriceToBasketMeterPrice($productId, $catalogUnitPrice, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    $price = round((float)$catalogUnitPrice, 2);
    $width = getProductSheetWidthMeters($productId, $iblockId);
    if ($width <= 0) {
        return $price;
    }

    return round($price * $width, 2);
}

function basketMeterPriceToCatalogSheetPrice($productId, $basketMeterPrice, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    $price = round((float)$basketMeterPrice, 2);
    $width = getProductSheetWidthMeters($productId, $iblockId);
    if ($width <= 0) {
        return $price;
    }

    return round($price / $width, 2);
}

function isBasicSheetProduct($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    if (!isSheetProduct(getPropVal($iblockId, $productId, 'SHIRINA_RASCHET'))) {
        return false;
    }

    // Листы заказываем кратно 1 м длины, даже если в 1С стоит «Только шт и 0,5 шт»
    if (isOnlyPiecesProduct(getPropVal($iblockId, $productId, 'TOLKO_SHT'))) {
        return false;
    }

    return true;
}

/**
 * Лист без +10% за неполную/сложную резку (только резы):
 * — «Только шт и 0,5 шт» (TOLKO_SHT_I_0_5_SHT)
 * — «Кратно 1м без наценки» (KRATNO_1M_BEZ_NATSENKI)
 */
function basicSheetSkipsIncompletePieceSurcharge($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    if (!isBasicSheetProduct($productId, $iblockId)) {
        return false;
    }

    if (isHalfPiecesProduct(getPropVal($iblockId, $productId, 'TOLKO_SHT_I_0_5_SHT'))) {
        return true;
    }

    return productHasKratno1mBezNatsenki($productId, $iblockId);
}

/**
 * «Продажа лист кратно 1,5 м»: целые листы и половинки без наценки, +10% только на остаток сверх ровной половины.
 */
function basicSheetHalfStepIsFree($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    return isBasicSheetProduct($productId, $iblockId)
        && !basicSheetSkipsIncompletePieceSurcharge($productId, $iblockId)
        && isOnlyPiecesProduct(getPropVal($iblockId, $productId, 'LIST_KRATNO_1_5M'));
}

/** @deprecated alias — то же, что basicSheetSkipsIncompletePieceSurcharge */
function basicSheetSkipsAllPieceSurcharges($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    return basicSheetSkipsIncompletePieceSurcharge($productId, $iblockId);
}

function getBasicSheetSurchargePercent()
{
    return 10;
}

function getBasicSheetWidthMeterSteps($lengthPerPiece, $width)
{
    $length = (float)$lengthPerPiece;
    $width = (float)$width;

    if ($length <= 0 || $width <= 0) {
        return null;
    }

    // Шаг заказа — 1 м по Длина_Расчет
    $lengthMeters = max(1, (int)round($length));

    return [
        'LENGTH_METERS' => $lengthMeters,
        'WIDTH_METERS' => $lengthMeters, // совместимость со старым ключом (число шагов по 1 м)
        'PIECE_STEP' => 1 / $lengthMeters,
        'AREA_STEP' => $width, // 1 м длины × ширина = м²
        'METER_STEP' => 1.0,
        'FULL_AREA' => $length * $width,
    ];
}

function snapBasicSheetPiecesByWidthMeter($pieces, $lengthPerPiece, $width)
{
    $steps = getBasicSheetWidthMeterSteps($lengthPerPiece, $width);
    if (!$steps) {
        return max(1, (int)round($pieces));
    }

    $pieceStep = $steps['PIECE_STEP'];
    $lengthUnits = max(1, (int)round(((float)$pieces) / $pieceStep));

    return round($lengthUnits * $pieceStep, 6);
}

function snapBasicSheetMetersByWidthMeter($metersQty, $lengthPerPiece, $width)
{
    $steps = getBasicSheetWidthMeterSteps($lengthPerPiece, $width);
    if (!$steps) {
        return (float)$metersQty;
    }

    $meterStep = $steps['METER_STEP'];
    $lengthUnits = max(1, (int)round(((float)$metersQty) / $meterStep));

    return round($lengthUnits * $meterStep, 5);
}

function getBasicSheetCuttingTipText()
{
    return 'Заказ в шт или м² — кратно 1 м длины. Резка по длине — кратно 0,1 м. '
        . 'Резы всегда оплачиваются по тарифу. '
        . 'Рез пополам (2 куска) — 1 рез. '
        . 'Больше резов — дополнительно +10% только на резанные куски. '
        . 'Неполная штука — +10% на кусок и 1 рез, целые без резки — по обычной цене.';
}

function getSheetHalfPiecesTipText()
{
    return 'Лист продаётся с шагом пол-листа (0,5 шт). Наценки +10% нет — оплачиваются только резы.';
}

function getBasicSheetHalfPiecesCuttingTipText()
{
    return 'Заказ в шт или м² — кратно 1 м длины. Резка по длине — кратно 0,1 м. '
        . 'Резы всегда оплачиваются по тарифу. '
        . 'Наценок (+10%) нет ни за неполную штуку, ни за сложную резку — только стоимость резов.';
}

function getBasicSheetPiecesTipText()
{
    return 'Штуки или м² — кратно 1 м длины (например, при длине 6 м шаг = 1/6 шт ≈ ширина листа в м²).';
}

function getBasicSheetDimensionsTipText()
{
    return 'Длина и ширина листа заданы производителем. Количество — в штуках или м², кратно 1 м длины.';
}

function snapCutLengthMeters($meters)
{
    $meters = (float)$meters;
    if ($meters <= 0) {
        return 0.0;
    }

    return round($meters / 0.1) * 0.1;
}

function parseCutLengthsFromPlanSegment($segment)
{
    $segment = trim((string)$segment);
    if ($segment === '') {
        return [];
    }

    $lengths = [];
    foreach (preg_split('/\s*\+\s*/u', $segment) ?: [] as $part) {
        $part = preg_replace('/^0(\d+)$/', '0.$1', trim(str_replace(',', '.', $part)));
        if (preg_match('/^(\d+(?:\.\d+)?)/', $part, $matches)) {
            $value = snapCutLengthMeters($matches[1]);
            if ($value > 0) {
                $lengths[] = $value;
            }
        }
    }

    return $lengths;
}

function getCutCountFromLengths(array $lengths)
{
    $count = count($lengths);

    return $count <= 1 ? 0 : $count - 1;
}

function analyzeBasicSheetCuttingPlan($planText, $productId = null)
{
    $result = [
        'hasComplexCut' => false,
        'hasHalfCut' => false,
        'hasIncompletePlan' => false,
        'complexPieces' => 0,
        'simplePieces' => 0,
        'totalCuts' => 0,
        'complexCuts' => 0,
        'simpleCuts' => 0,
        'incompletePlanCuts' => 0,
        'incompleteCutPrice' => null,
        'incompletePlanCutsFee' => 0.0,
        'cutsFee' => 0.0,
    ];

    $priceByCode = [];
    $defaultCutPrice = 0.0;
    if ($productId) {
        foreach (getProductCuttingServices((int)$productId) as $service) {
            $code = (string)($service['CODE'] ?? '');
            $price = (float)($service['VALUE'] ?? 0);
            if ($code === '') {
                continue;
            }
            $priceByCode[$code] = $price;
            if ($defaultCutPrice <= 0 && $price > 0) {
                $defaultCutPrice = $price;
            }
        }
    }

    foreach (preg_split('/\R+/u', trim((string)$planText)) ?: [] as $line) {
        $line = trim((string)$line);
        if ($line === '') {
            continue;
        }

        $qty = 0;
        $typeCode = '';
        $cutsSegment = '';
        $isIncompleteLine = false;

        if (preg_match('/^неполн\w*\s*\|\s*([^|]+)\|\s*([^|]+)\s*\|/ui', $line, $matches)) {
            $isIncompleteLine = true;
            $qty = 1;
            $typeCode = trim($matches[1]);
            $cutsSegment = $matches[2];
        } elseif (preg_match('/^(\d+)\s*шт\s*\|\s*([^|]+)\|\s*([^|]+)\s*\|/ui', $line, $matches)) {
            $qty = (int)$matches[1];
            $typeCode = trim($matches[2]);
            $cutsSegment = $matches[3];
        } elseif (preg_match('/^(\d+)\s*шт\s*[—\-:]\s*(.+)$/ui', $line, $matches)) {
            $qty = (int)$matches[1];
            $cutsSegment = preg_replace('/\s*м\s*$/ui', '', trim($matches[2]));
        } elseif (preg_match('/^(\d+)\s*[-–—]\s*(.+)$/u', $line, $matches)) {
            $qty = (int)$matches[1];
            $cutsSegment = trim($matches[2]);
        }

        if ($qty <= 0) {
            continue;
        }

        $cutPrice = $priceByCode[$typeCode] ?? $defaultCutPrice;
        if ($isIncompleteLine && $result['incompleteCutPrice'] === null) {
            // этим же типом неполную отрезают от целой штуки
            $result['incompleteCutPrice'] = (float)$cutPrice;
        }

        $cutCount = getCutCountFromLengths(parseCutLengthsFromPlanSegment($cutsSegment));
        if ($cutCount <= 0) {
            continue;
        }

        $lineFee = $cutCount * $qty * $cutPrice;
        $result['cutsFee'] += $lineFee;
        $result['totalCuts'] += $cutCount * $qty;

        if ($isIncompleteLine) {
            $result['hasIncompletePlan'] = true;
            $result['incompletePlanCuts'] += $cutCount * $qty;
            $result['incompletePlanCutsFee'] += $lineFee;
            continue;
        }

        if ($cutCount >= 2) {
            $result['hasComplexCut'] = true;
            $result['complexPieces'] += $qty;
            $result['complexCuts'] += $cutCount * $qty;
        } else {
            $result['hasHalfCut'] = true;
            $result['simplePieces'] += $qty;
            $result['simpleCuts'] += $qty;
        }
    }

    $result['cutsFee'] = round((float)$result['cutsFee'], 2);
    $result['incompletePlanCutsFee'] = round((float)$result['incompletePlanCutsFee'], 2);

    return $result;
}

/**
 * Детальная разбивка металла/резки для листа (целые / резанные / неполная / резы).
 */
function buildBasicSheetPositionBreakdown($productId, $quantity, $iblockId = METPLUS_CATALOG_IBLOCK_ID, $planText = null)
{
    $length = getLengthProduct($iblockId, $productId);
    $quantity = (float)$quantity;
    if ($length <= 0 || $quantity <= 0 || !isBasicSheetProduct($productId, $iblockId)) {
        return null;
    }

    $basePriceRow = fetchCatalogPriceRow($productId, 17);
    if (!$basePriceRow) {
        return null;
    }

    // В каталоге ₽/м²; дальше считаем в ₽/пог.м (× ширина), т.к. $quantity — длина
    $baseUnit = catalogSheetPriceToBasketMeterPrice($productId, (float)$basePriceRow['PRICE'], $iblockId);
    $percent = getBasicSheetSurchargePercent();
    $surchargeUnit = round($baseUnit * (1 + $percent / 100), 2);
    $skipAllSurcharge = basicSheetSkipsIncompletePieceSurcharge($productId, $iblockId);

    if ($planText === null) {
        $planText = (string)(getBasketItemPropForPrice($productId, $quantity, 'CUTTING_PLAN_TEXT') ?? '');
        $enabled = (string)(getBasketItemPropForPrice($productId, $quantity, 'CUTTING_ENABLED') ?? '');
        if ($enabled !== 'Y') {
            $planText = '';
        }
    }

    $analysis = analyzeBasicSheetCuttingPlan($planText, $productId);
    $split = splitQuantityForPieceSurcharge($quantity, $length);

    $incompleteRaw = (float)$split['surcharge_meters'];
    $incompleteMeters = $skipAllSurcharge ? 0.0 : $incompleteRaw;
    $incompleteAtBaseMeters = $skipAllSurcharge ? $incompleteRaw : 0.0;
    $halfStepFree = !$skipAllSurcharge && basicSheetHalfStepIsFree($productId, $iblockId);
    if ($halfStepFree) {
        $half = $length / 2;
        $incompleteAtBaseMeters = round(floor($incompleteRaw / $half + 1e-9) * $half, 6);
        $incompleteMeters = round(max(0, $incompleteRaw - $incompleteAtBaseMeters), 6);
    }
    $wholeMetersAvailable = round(max(0, $quantity - $incompleteRaw), 6);

    $complexPieces = min((int)$analysis['complexPieces'], (int)floor(($wholeMetersAvailable / $length) + 1e-9));
    $complexMeters = round($complexPieces * $length, 6);
    $simplePieces = min((int)$analysis['simplePieces'], max(0, (int)floor(($wholeMetersAvailable - $complexMeters) / $length + 1e-9)));
    $simpleMeters = round($simplePieces * $length, 6);

    $uncutMeters = round(max(0, $wholeMetersAvailable - $complexMeters - $simpleMeters), 6);
    $uncutPieces = $length > 0 ? $uncutMeters / $length : 0;
    $incompletePieces = $length > 0 ? $incompleteMeters / $length : 0;
    $incompleteAtBasePieces = $length > 0 ? $incompleteAtBaseMeters / $length : 0;

    $uncutSum = round($uncutMeters * $baseUnit, 2);
    $simpleSum = round($simpleMeters * $baseUnit, 2);
    // Флаг 0,5 шт: без +10% даже на сложную резку. Иначе +10% на резанные.
    $complexUnit = $skipAllSurcharge ? $baseUnit : $surchargeUnit;
    $complexSum = round($complexMeters * $complexUnit, 2);
    $incompleteSum = round($incompleteMeters * $surchargeUnit, 2);
    $incompleteAtBaseSum = round($incompleteAtBaseMeters * $baseUnit, 2);

    $metalSum = round($uncutSum + $simpleSum + $complexSum + $incompleteSum + $incompleteAtBaseSum, 2);
    $metalMeters = round($uncutMeters + $simpleMeters + $complexMeters + $incompleteMeters + $incompleteAtBaseMeters, 6);
    $blended = $metalMeters > 0.0001 ? round($metalSum / $metalMeters, 2) : $baseUnit;

    $lines = [];
    if ($uncutMeters > 0.0001) {
        $lines[] = [
            'KIND' => 'uncut',
            'LABEL' => 'Целые без резки',
            'TEXT' => formatIncompletePieceFraction($uncutPieces) . ' шт × ' . formatBasketMoney($length) . ' м = '
                . formatBasketMoney($uncutMeters) . ' м × ' . formatBasketMoney($baseUnit) . ' ₽ = '
                . formatBasketMoney($uncutSum) . ' ₽',
            'SUM' => $uncutSum,
        ];
    }
    if ($simpleMeters > 0.0001) {
        $cuts = (int)$analysis['simpleCuts'];
        $lines[] = [
            'KIND' => 'simple_cut',
            'LABEL' => 'Резанные (1 рез)',
            'TEXT' => formatIncompletePieceFraction($simplePieces) . ' шт × ' . formatBasketMoney($length) . ' м = '
                . formatBasketMoney($simpleMeters) . ' м × ' . formatBasketMoney($baseUnit) . ' ₽ = '
                . formatBasketMoney($simpleSum) . ' ₽'
                . ($cuts > 0 ? ' · резов: ' . $cuts : ''),
            'SUM' => $simpleSum,
        ];
    }
    if ($complexMeters > 0.0001) {
        $cuts = (int)$analysis['complexCuts'];
        if ($skipAllSurcharge) {
            $lines[] = [
                'KIND' => 'complex_cut',
                'LABEL' => 'Резанные',
                'TEXT' => formatIncompletePieceFraction($complexPieces) . ' шт × ' . formatBasketMoney($length) . ' м = '
                    . formatBasketMoney($complexMeters) . ' м × ' . formatBasketMoney($baseUnit) . ' ₽ = '
                    . formatBasketMoney($complexSum) . ' ₽'
                    . ($cuts > 0 ? ' · резов: ' . $cuts . ' (без наценки)' : ' (без наценки)'),
                'SUM' => $complexSum,
            ];
        } else {
            $lines[] = [
                'KIND' => 'complex_cut',
                'LABEL' => 'Резанные (сложная резка)',
                'TEXT' => formatIncompletePieceFraction($complexPieces) . ' шт × ' . formatBasketMoney($length) . ' м = '
                    . formatBasketMoney($complexMeters) . ' м × ' . formatBasketMoney($surchargeUnit) . ' ₽ (+'
                    . $percent . '%) = ' . formatBasketMoney($complexSum) . ' ₽'
                    . ($cuts > 0 ? ' · резов: ' . $cuts : ''),
                'SUM' => $complexSum,
            ];
        }
    }
    if ($incompleteMeters > 0.0001) {
        $lines[] = [
            'KIND' => 'incomplete',
            'LABEL' => 'Неполная штука',
            'TEXT' => formatIncompletePieceFraction($incompletePieces) . ' шт = '
                . formatBasketMoney($incompleteMeters) . ' м × ' . formatBasketMoney($surchargeUnit) . ' ₽ (+'
                . $percent . '%) = ' . formatBasketMoney($incompleteSum) . ' ₽',
            'SUM' => $incompleteSum,
        ];
    }
    if ($incompleteAtBaseMeters > 0.0001) {
        $lines[] = [
            'KIND' => 'incomplete_free',
            'LABEL' => $halfStepFree ? 'Пол-листа (без наценки)' : 'Неполная (без наценки)',
            'TEXT' => formatIncompletePieceFraction($incompleteAtBasePieces) . ' шт = '
                . formatBasketMoney($incompleteAtBaseMeters) . ' м × ' . formatBasketMoney($baseUnit) . ' ₽ = '
                . formatBasketMoney($incompleteAtBaseSum) . ' ₽',
            'SUM' => $incompleteAtBaseSum,
        ];
    }

    $complexCuts = (int)($analysis['complexCuts'] ?? 0);
    $simpleCuts = (int)($analysis['simpleCuts'] ?? 0);
    $totalCuts = (int)($analysis['totalCuts'] ?? 0);
    $cutsFee = (float)($analysis['cutsFee'] ?? 0);

    // Неполная штука всегда = 1 рез (отрезать от целой); раскрой неполной по плану — сверх него
    $incompleteCutFee = 0.0;
    $incompleteCutCount = 0;
    $hasIncompletePlan = !empty($analysis['hasIncompletePlan']);
    if ($incompleteRaw > 0.0001) {
        $incompleteCutCount = 1;
        $defaultCutPrice = 0.0;
        foreach (getProductCuttingServices((int)$productId) as $service) {
            $price = (float)($service['VALUE'] ?? 0);
            if ($price > 0) {
                $defaultCutPrice = $price;
                break;
            }
        }
        $incompleteCutFee = $analysis['incompleteCutPrice'] ?? $defaultCutPrice;
        $cutsFee = round($cutsFee + $incompleteCutFee, 2);
        $totalCuts += $incompleteCutCount;
    }

    if ($totalCuts > 0 || $cutsFee > 0.0001) {
        $cutsText = formatBasketMoney($cutsFee) . ' ₽';
        if ($totalCuts > 0) {
            $cutsText .= ' (' . $totalCuts . ' рез.)';
        }
        if ($incompleteCutCount > 0) {
            $cutsText .= ' · в т.ч. 1 рез за неполную '
                . formatIncompletePieceFraction($length > 0 ? $incompleteRaw / $length : 0) . ' шт';
        }
        if ($hasIncompletePlan && (int)($analysis['incompletePlanCuts'] ?? 0) > 0) {
            $cutsText .= ' · раскрой неполной: ' . (int)$analysis['incompletePlanCuts'] . ' рез.';
        }
        if ($complexCuts > 0 && !$skipAllSurcharge) {
            $cutsText .= ' · плюс +' . $percent . '% на резанные куски';
        }
        $lines[] = [
            'KIND' => 'cuts_fee',
            'LABEL' => 'Оплата резов',
            'TEXT' => $cutsText,
            'SUM' => $cutsFee,
        ];
    }

    $grandTotal = round($metalSum + $cutsFee, 2);

    $lines[] = [
        'KIND' => 'metal_total',
        'LABEL' => 'Металл',
        'TEXT' => 'Металл: ' . formatBasketMoney($metalSum) . ' ₽ · средняя '
            . formatBasketMoney($blended) . ' ₽/м',
        'SUM' => $metalSum,
    ];
    if ($cutsFee > 0.0001) {
        $lines[] = [
            'KIND' => 'grand_total',
            'LABEL' => 'С резкой',
            'TEXT' => 'С резкой: ' . formatBasketMoney($grandTotal) . ' ₽',
            'SUM' => $grandTotal,
        ];
    }

    $hasSurcharge = !$skipAllSurcharge && ($complexMeters > 0.0001 || $incompleteMeters > 0.0001);

    return [
        'PERCENT' => $percent,
        'BASE_UNIT' => $baseUnit,
        'SURCHARGE_UNIT' => $surchargeUnit,
        'BLENDED_PRICE' => $blended,
        'METAL_SUM' => $metalSum,
        'CUTS_FEE' => $cutsFee,
        'GRAND_TOTAL' => $grandTotal,
        'UNCUT_METERS' => $uncutMeters,
        'SIMPLE_METERS' => $simpleMeters,
        'COMPLEX_METERS' => $complexMeters,
        'INCOMPLETE_METERS' => $incompleteMeters,
        'COMPLEX_PIECES' => $complexPieces,
        'SIMPLE_PIECES' => $simplePieces,
        'UNCUT_PIECES' => $uncutPieces,
        'INCOMPLETE_PIECES' => $incompletePieces,
        'ANALYSIS' => $analysis,
        'LINES' => $lines,
        'HAS_SURCHARGE' => $hasSurcharge,
        'NOTE' => $hasSurcharge
            ? ('Разбивка цены · средняя ' . formatBasketMoney($blended) . ' ₽/м')
            : 'Цена за метр',
    ];
}

function getBasketItemPropForPrice($productId, $quantity, $propCode)
{
    if (!\Bitrix\Main\Loader::includeModule('sale')) {
        return null;
    }

    $basket = \Bitrix\Sale\Basket::loadItemsForFUser(
        \Bitrix\Sale\Fuser::getId(),
        \Bitrix\Main\Context::getCurrent()->getSite()
    );

    $candidates = [];

    foreach ($basket as $basketItem) {
        if ((int)$basketItem->getProductId() !== (int)$productId) {
            continue;
        }

        foreach ($basketItem->getPropertyCollection() as $property) {
            if ((string)$property->getField('CODE') !== (string)$propCode) {
                continue;
            }

            $candidates[] = [
                'quantity' => (float)$basketItem->getQuantity(),
                'value' => $property->getField('VALUE'),
            ];
            break;
        }
    }

    if (!$candidates) {
        return null;
    }

    foreach ($candidates as $candidate) {
        if (abs($candidate['quantity'] - (float)$quantity) <= 0.0001) {
            return $candidate['value'];
        }
    }

    return count($candidates) === 1 ? $candidates[0]['value'] : null;
}

function refreshBasketItemCustomPrice(\Bitrix\Sale\BasketItem $basketItem)
{
    global $USER;

    if (!\Bitrix\Main\Loader::includeModule('catalog')) {
        return false;
    }

    $productId = (int)$basketItem->getProductId();
    $quantity = (float)$basketItem->getQuantity();

    if ($productId <= 0 || $quantity <= 0) {
        return false;
    }

    $optimal = \CCatalogProduct::GetOptimalPrice(
        $productId,
        $quantity,
        is_object($USER) ? $USER->GetUserGroupArray() : [],
        'N'
    );

    if (empty($optimal['RESULT_PRICE']['DISCOUNT_PRICE'])) {
        return false;
    }

    $basePrice = (float)$optimal['RESULT_PRICE']['BASE_PRICE'];
    $discountPrice = (float)$optimal['RESULT_PRICE']['DISCOUNT_PRICE'];

    $fields = [
        'PRICE' => $discountPrice,
        'BASE_PRICE' => $basePrice,
        'DISCOUNT_PRICE' => max(0, $basePrice - $discountPrice),
        'CUSTOM_PRICE' => 'N',
    ];

    if (!empty($optimal['PRICE']['NOTES'])) {
        $fields['NOTES'] = (string)$optimal['PRICE']['NOTES'];
    }

    $basketItem->setFields($fields);

    return true;
}

function formatBasketPriceNoteLabel($surchargePercent = null)
{
    $label = 'Цена за метр';

    if ($surchargePercent !== null && $surchargePercent > 0) {
        return $label . ' +' . (int)$surchargePercent . '%';
    }

    return $label;
}

/**
 * Текст/данные разбивки: целые по обычной цене, кусок с наценкой.
 */
function buildPieceSurchargeBreakdown(array $split, $lengthPerPiece, $percent, $baseUnitPrice, $surchargeUnitPrice, $blendedPrice)
{
    $length = (float)$lengthPerPiece;
    $baseMeters = (float)($split['base_meters'] ?? 0);
    $surchargeMeters = (float)($split['surcharge_meters'] ?? 0);
    $percent = (int)$percent;

    $basePieces = $length > 0 ? $baseMeters / $length : 0;
    $surchargePieces = $length > 0 ? $surchargeMeters / $length : 0;

    $basePiecesText = formatIncompletePieceFraction($basePieces);
    // для целых шагов 0.5 показывать как 0.5
    if ($length > 0 && abs($basePieces - round($basePieces * 2) / 2) < 0.001) {
        $halfSteps = round($basePieces * 2) / 2;
        $basePiecesText = (abs($halfSteps - (int)$halfSteps) < 0.001)
            ? (string)(int)$halfSteps
            : rtrim(rtrim(number_format($halfSteps, 1, '.', ''), '0'), '.');
    }

    $surchargePiecesText = formatIncompletePieceFraction($surchargePieces);

    $lines = [];
    if ($baseMeters > 0.0001) {
        $lines[] = [
            'TEXT' => $basePiecesText . ' шт — обычная цена ('
                . formatBasketMoney($baseUnitPrice) . '/м)',
        ];
    }
    if ($surchargeMeters > 0.0001) {
        $label = $baseMeters > 0.0001 ? ('Кусок ' . $surchargePiecesText . ' шт') : 'Весь объём';
        $lines[] = [
            'TEXT' => $label . ' — +' . $percent . '% ('
                . formatBasketMoney($surchargeUnitPrice) . '/м)',
        ];
    }

    if ($baseMeters <= 0.0001) {
        $note = 'Наценка +' . $percent . '% (не кратно шт)';
    } else {
        $note = 'Наценка +' . $percent . '% только на кусок';
        if ($blendedPrice > 0) {
            $note .= ' · средняя ' . formatBasketMoney($blendedPrice) . '/м';
        }
    }

    $plainLines = [];
    foreach ($lines as $line) {
        $plainLines[] = $line['TEXT'];
    }

    return [
        'PERCENT' => $percent,
        'NOTE' => $note,
        'LINES' => $lines,
        'BASE_METERS' => $baseMeters,
        'SURCHARGE_METERS' => $surchargeMeters,
        'BASE_PIECES_TEXT' => $basePiecesText,
        'SURCHARGE_PIECES_TEXT' => $surchargePiecesText,
        'BASE_UNIT_PRICE' => (float)$baseUnitPrice,
        'SURCHARGE_UNIT_PRICE' => (float)$surchargeUnitPrice,
        'BLENDED_PRICE' => (float)$blendedPrice,
        'HTML' => implode("\n", array_merge([$note], $plainLines)),
    ];
}

function formatPieceSurchargePriceNote(array $split, $lengthPerPiece, $percent, $baseUnitPrice, $surchargeUnitPrice, $blendedPrice)
{
    $breakdown = buildPieceSurchargeBreakdown(
        $split,
        $lengthPerPiece,
        $percent,
        $baseUnitPrice,
        $surchargeUnitPrice,
        $blendedPrice
    );

    return $breakdown['HTML'];
}

function formatBasketMoney($value)
{
    return number_format((float)$value, 2, '.', ' ');
}

/**
 * Математическое округление денег до 0,1 ₽.
 */
function roundBasketMoneyTenths($value)
{
    return round((float)$value, 1, PHP_ROUND_HALF_UP);
}

/**
 * Сумма позиции / итог корзины: до 0,1 ₽.
 */
function formatBasketSumMoney($value)
{
    return number_format(roundBasketMoneyTenths($value), 1, '.', ' ') . ' ₽';
}

function basicSheetQuantityNeedsPlus10($productId, $quantity, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    if (!isBasicSheetProduct($productId, $iblockId)) {
        return false;
    }

    if (basicSheetSkipsIncompletePieceSurcharge($productId, $iblockId)) {
        return false;
    }

    $length = getLengthProduct($iblockId, $productId);

    return quantityNeedsMeterSurcharge($quantity, basicSheetHalfStepIsFree($productId, $iblockId) ? $length / 2 : $length);
}

/**
 * Данные наценки за кусок для позиции корзины (или null).
 */
function resolveBasketPieceSurchargeData(array $rowData)
{
    $productId = (int)($rowData['PRODUCT_ID'] ?? 0);
    $quantity = (float)($rowData['QUANTITY'] ?? 0);

    if ($productId <= 0 || $quantity <= 0 || !isCustomPrice(METPLUS_CATALOG_IBLOCK_ID, $productId)) {
        return null;
    }

    $length = getLengthProduct(METPLUS_CATALOG_IBLOCK_ID, $productId);
    if ($length <= 0) {
        return null;
    }

    $basePriceRow = fetchCatalogPriceRow($productId, 17);
    if (!$basePriceRow) {
        return null;
    }

    $baseUnit = (float)$basePriceRow['PRICE'];

    if (isBasicSheetProduct($productId)) {
        $breakdown = buildBasicSheetPositionBreakdown($productId, $quantity);
        if (!$breakdown || empty($breakdown['HAS_SURCHARGE'])) {
            return null;
        }

        $displayLines = [];
        foreach ($breakdown['LINES'] as $line) {
            if (($line['KIND'] ?? '') === 'metal_total') {
                continue;
            }
            $displayLines[] = [
                'TEXT' => ($line['LABEL'] ?? '') . ': ' . ($line['TEXT'] ?? ''),
            ];
        }
        $displayLines[] = [
            'TEXT' => $breakdown['LINES'][count($breakdown['LINES']) - 1]['TEXT'] ?? '',
        ];

        return [
            'PERCENT' => (int)$breakdown['PERCENT'],
            'NOTE' => (string)$breakdown['NOTE'],
            'LINES' => $displayLines,
            'BASE_METERS' => (float)$breakdown['UNCUT_METERS'] + (float)$breakdown['SIMPLE_METERS'],
            'SURCHARGE_METERS' => (float)$breakdown['COMPLEX_METERS'] + (float)$breakdown['INCOMPLETE_METERS'],
            'BASE_PIECES_TEXT' => formatIncompletePieceFraction((float)$breakdown['UNCUT_PIECES'] + (float)$breakdown['SIMPLE_PIECES']),
            'SURCHARGE_PIECES_TEXT' => formatIncompletePieceFraction((float)$breakdown['COMPLEX_PIECES'] + (float)$breakdown['INCOMPLETE_PIECES']),
            'BASE_UNIT_PRICE' => (float)$breakdown['BASE_UNIT'],
            'SURCHARGE_UNIT_PRICE' => (float)$breakdown['SURCHARGE_UNIT'],
            'BLENDED_PRICE' => (float)$breakdown['BLENDED_PRICE'],
            'HTML' => implode("\n", array_merge(
                [(string)$breakdown['NOTE']],
                array_map(static function ($l) {
                    return (string)($l['TEXT'] ?? '');
                }, $displayLines)
            )),
            'DETAIL' => $breakdown,
        ];
    }

    if (productAllowsFreeMeterCutting($productId)) {
        return null;
    }

    $meterStep = getPipeMeterSurchargeStepMeters($length);
    if (!quantityNeedsMeterSurcharge($quantity, $meterStep)) {
        return null;
    }

    $plus20 = fetchCatalogPriceRow($productId, 18);
    $surchargeUnit = $plus20 ? (float)$plus20['PRICE'] : round($baseUnit * 1.2, 2);
    $split = [
        'base_meters' => 0.0,
        'surcharge_meters' => $quantity,
        'base_steps' => 0,
    ];

    return buildPieceSurchargeBreakdown($split, $length, 20, $baseUnit, $surchargeUnit, $surchargeUnit);
}

function resolveBasketSurchargePercent(array $rowData)
{
    $pieceData = resolveBasketPieceSurchargeData($rowData);
    if ($pieceData) {
        return (int)$pieceData['PERCENT'];
    }

    if (!empty($rowData['CUTTING_SURCHARGE_10'])) {
        return getBasicSheetSurchargePercent();
    }

    $notes = (string)($rowData['NOTES'] ?? '');
    if (preg_match('/\+(\d+)%/u', $notes, $matches)) {
        return (int)$matches[1];
    }

    return null;
}

function applyBasketCustomPriceDisplay(array &$rowData)
{
    $productId = (int)($rowData['PRODUCT_ID'] ?? 0);
    if ($productId <= 0 || !isCustomPrice(METPLUS_CATALOG_IBLOCK_ID, $productId)) {
        return;
    }

    if (!\Bitrix\Main\Loader::includeModule('catalog')) {
        return;
    }

    $currency = (string)$rowData['CURRENCY'];
    $quantity = (float)$rowData['QUANTITY'];
    $sheetWidth = (float)($rowData['BASKET_WIDTH'] ?? getProductSheetWidthMeters($productId));
    $isSheet = isSheetProduct($sheetWidth);

    if (isBasicSheetProduct($productId)) {
        $planText = !empty($rowData['CUTTING_ENABLED'])
            ? (string)($rowData['CUTTING_PLAN_TEXT'] ?? '')
            : '';
        $breakdown = buildBasicSheetPositionBreakdown($productId, $quantity, METPLUS_CATALOG_IBLOCK_ID, $planText);
        if ($breakdown) {
            $blended = (float)$breakdown['BLENDED_PRICE']; // ₽/пог.м
            // сумма позиции = металл + наценки; резы — в «Резка» внизу корзины
            $sum = (float)$breakdown['METAL_SUM'] > 0
                ? \Bitrix\Sale\PriceMaths::roundPrecision((float)$breakdown['METAL_SUM'])
                : \Bitrix\Sale\PriceMaths::roundPrecision($blended * $quantity);
            $priceMeter = $quantity > 0.0001 ? round($sum / $quantity, 2) : $blended;
            // В UI для листа показываем ₽/м² (как в каталоге)
            $priceShow = $isSheet
                ? basketMeterPriceToCatalogSheetPrice($productId, $priceMeter)
                : $priceMeter;
            $rowData['NOTES'] = (string)$breakdown['NOTE'];
            $rowData['PRICE'] = $priceShow;
            $rowData['PRICE_FORMATED'] = CCurrencyLang::CurrencyFormat($priceShow, $currency, true);
            $rowData['FULL_PRICE'] = $priceShow;
            $rowData['FULL_PRICE_FORMATED'] = $rowData['PRICE_FORMATED'];
            $rowData['DISCOUNT_PRICE'] = 0;
            $rowData['SHOW_DISCOUNT_PRICE'] = false;

            $rowData['SUM_PRICE'] = roundBasketMoneyTenths($sum);
            $rowData['SUM_PRICE_FORMATED'] = formatBasketSumMoney($sum);

            if (!empty($breakdown['HAS_SURCHARGE'])) {
                $displayLines = [];
                foreach ($breakdown['LINES'] as $line) {
                    $kind = (string)($line['KIND'] ?? '');
                    if (in_array($kind, ['cuts_fee', 'grand_total'], true)) {
                        continue;
                    }
                    if (in_array($kind, ['metal_total', 'grand_total'], true)) {
                        $displayLines[] = ['TEXT' => (string)($line['TEXT'] ?? '')];
                        continue;
                    }
                    $displayLines[] = [
                        'TEXT' => ($line['LABEL'] ?? '') . ': ' . ($line['TEXT'] ?? ''),
                    ];
                }
                $rowData['SURCHARGE_BREAKDOWN'] = $breakdown;
                $rowData['SURCHARGE_BREAKDOWN_LINES'] = $displayLines;
                $rowData['HAS_PIECE_SURCHARGE'] = true;
            } else {
                $rowData['HAS_PIECE_SURCHARGE'] = false;
                $rowData['SURCHARGE_BREAKDOWN_LINES'] = [];
            }

            return;
        }
    }

    $pieceData = resolveBasketPieceSurchargeData($rowData);

    if ($pieceData) {
        $priceMeter = (float)$pieceData['BLENDED_PRICE'];
        $priceShow = $isSheet
            ? basketMeterPriceToCatalogSheetPrice($productId, $priceMeter)
            : $priceMeter;
        $rowData['NOTES'] = $pieceData['NOTE'];
        $rowData['SURCHARGE_BREAKDOWN'] = $pieceData;
        $rowData['SURCHARGE_BREAKDOWN_LINES'] = $pieceData['LINES'];
        $rowData['HAS_PIECE_SURCHARGE'] = true;

        $rowData['PRICE'] = $priceShow;
        $rowData['PRICE_FORMATED'] = CCurrencyLang::CurrencyFormat($priceShow, $currency, true);
        $rowData['FULL_PRICE'] = $priceShow;
        $rowData['FULL_PRICE_FORMATED'] = $rowData['PRICE_FORMATED'];
        $rowData['DISCOUNT_PRICE'] = 0;
        $rowData['SHOW_DISCOUNT_PRICE'] = false;

        $sum = \Bitrix\Sale\PriceMaths::roundPrecision($priceMeter * $quantity);
        $rowData['SUM_PRICE'] = roundBasketMoneyTenths($sum);
        $rowData['SUM_PRICE_FORMATED'] = formatBasketSumMoney($sum);

        return;
    }

    // Листы без наценки (в т.ч. «только шт»): сумма = ₽/м² × площадь
    if ($isSheet && $sheetWidth > 0 && $quantity > 0) {
        $catalogRow = fetchCatalogPriceRow($productId, 17);
        if ($catalogRow) {
            $priceM2 = round((float)$catalogRow['PRICE'], 2);
            $linear = catalogSheetPriceToBasketMeterPrice($productId, $priceM2);
            $sum = \Bitrix\Sale\PriceMaths::roundPrecision($linear * $quantity);
            $rowData['PRICE'] = $priceM2;
            $rowData['PRICE_FORMATED'] = CCurrencyLang::CurrencyFormat($priceM2, $currency, true);
            $rowData['FULL_PRICE'] = $priceM2;
            $rowData['FULL_PRICE_FORMATED'] = $rowData['PRICE_FORMATED'];
            $rowData['DISCOUNT_PRICE'] = 0;
            $rowData['SHOW_DISCOUNT_PRICE'] = false;
            $rowData['SUM_PRICE'] = roundBasketMoneyTenths($sum);
            $rowData['SUM_PRICE_FORMATED'] = formatBasketSumMoney($sum);
            $rowData['HAS_PIECE_SURCHARGE'] = false;
            $rowData['SURCHARGE_BREAKDOWN_LINES'] = [];
            $rowData['NOTES'] = 'Цена за м²';
            return;
        }
    }

    $rowData['HAS_PIECE_SURCHARGE'] = false;
    $rowData['SURCHARGE_BREAKDOWN_LINES'] = [];
    $rowData['NOTES'] = formatBasketPriceNoteLabel(null);
}

function getSheetCuttingTipText()
{
    return 'Заказ в шт или м² — кратно 1 м длины. Без наценки за неполную штуку — только стоимость резов.';
}

function getHalfPiecesCuttingLegendText($isSheet = false)
{
    return $isSheet
        ? 'Кратно 1 м длины · без наценки за кусок · только резы'
        : 'Кратно 0,5 шт. в заказе';
}

function isWeightFrom500Product($value)
{
    return isOnlyPiecesProduct($value);
}

/** Порог «заказ по весу» из свойств товара: 500 / 1000 / null. */
function getProductMinBulkWeightKg(array $properties)
{
    $min = null;

    if (isWeightFrom500Product($properties['SHT_M_VES_OT500_KG']['VALUE'] ?? '')) {
        $min = 500;
    }

    if (isWeightFrom500Product($properties['SHT_M_VES_OT_1000_KG']['VALUE'] ?? '')) {
        $min = max((int)$min, 1000);
    }

    return $min;
}

function getProductMinBulkWeightKgById($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    $productId = (int)$productId;
    if ($productId <= 0) {
        return null;
    }

    return getProductMinBulkWeightKg([
        'SHT_M_VES_OT500_KG' => ['VALUE' => getPropVal($iblockId, $productId, 'SHT_M_VES_OT500_KG')],
        'SHT_M_VES_OT_1000_KG' => ['VALUE' => getPropVal($iblockId, $productId, 'SHT_M_VES_OT_1000_KG')],
    ]);
}

/** Свойства «_5/_6 Продажа шт, м, вес от 500/1000 кг». */
function productHasShtMVesSale($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    return getProductMinBulkWeightKgById($productId, $iblockId) !== null;
}

/**
 * Метры только кратно штукам: _5/_6 без «только шт» и без «0,5 шт».
 */
function productRequiresWholePieceMeters($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    if (!productHasShtMVesSale($productId, $iblockId)) {
        return false;
    }

    if (isOnlyPiecesProduct(getPropVal($iblockId, $productId, 'TOLKO_SHT'))) {
        return false;
    }

    if (isHalfPiecesProduct(getPropVal($iblockId, $productId, 'TOLKO_SHT_I_0_5_SHT'))) {
        return false;
    }

    return true;
}

function productQuantityIsBulkWeightOrder($productId, $metersQty, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    $min = getProductMinBulkWeightKgById($productId, $iblockId);
    if ($min === null) {
        return false;
    }

    $weightPerMeter = getProductWeightPerMeterKg($productId, $iblockId);
    if ($weightPerMeter <= 0) {
        return false;
    }

    return ((float)$metersQty * $weightPerMeter) + 0.0001 >= $min;
}

/**
 * Ниже порога веса — кратно штукам; от порога — пересчёт кг→м без округления до штуки.
 */
function snapShtMVesMetersQuantity($productId, $metersQty, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    $metersQty = (float)$metersQty;
    $lengthPerPiece = (float)getPropVal($iblockId, $productId, 'DLINA_RASCHET');

    if (productQuantityIsBulkWeightOrder($productId, $metersQty, $iblockId)) {
        return round($metersQty, 5);
    }

    return snapWholePieceMetersQuantity($metersQty, $lengthPerPiece);
}

function getMinBulkWeightKg()
{
    return 500;
}

function getWeightFrom500TipText($minBulkWeight = null)
{
    $min = (int)($minBulkWeight ?? getMinBulkWeightKg());

    return 'До ' . $min . ' кг — заказ целыми штуками, метры кратно штукам. От ' . $min . ' кг — можно указать вес с точностью до грамм.';
}

function getWeightFrom500PiecesTipText($minBulkWeight = null)
{
    $min = (int)($minBulkWeight ?? getMinBulkWeightKg());

    return 'Вес считается из штук или метров. Чтобы заказать от ' . $min . ' кг по весу — кликните в поле веса и введите значение.';
}

function getWeightFrom500BulkTipText($minBulkWeight = null)
{
    $min = (int)($minBulkWeight ?? getMinBulkWeightKg());

    return 'Заказ по весу от ' . $min . ' кг. Метры и штуки пересчитываются автоматически.';
}

function formatBulkWeightBadgeLabel($minBulkWeight)
{
    return (int)$minBulkWeight . '+';
}

function getBulkWeightLegendText($minBulkWeight)
{
    $min = (int)$minBulkWeight;

    return 'От ' . $min . ' кг можно заказать по весу';
}

function formatBasketQtyNumber($value, $decimals = 2)
{
    if ($value === null || $value === '') {
        return '';
    }

    $formatted = number_format((float)$value, $decimals, '.', '');

    return rtrim(rtrim($formatted, '0'), '.');
}

/**
 * Товар без Длина_Расчет и без ширины (мотки и т.п.):
 * в корзине QUANTITY = штуки, колонка м/м² не используется.
 */
function isNoLengthBasketProduct($productId, $iblockId = METPLUS_CATALOG_IBLOCK_ID)
{
    $productId = (int)$productId;
    if ($productId <= 0) {
        return false;
    }

    if (floatval(getPropVal($iblockId, $productId, 'DLINA_RASCHET')) > 0) {
        return false;
    }

    if (floatval(getPropVal($iblockId, $productId, 'SHIRINA_RASCHET')) > 0) {
        return false;
    }

    return true;
}

function getBasketItemQuantityDisplay($productId, $metersQuantity)
{
    $iblockId = METPLUS_CATALOG_IBLOCK_ID;
    $metersQty = (float)$metersQuantity;
    $lengthPerPiece = floatval(getPropVal($iblockId, $productId, 'DLINA_RASCHET'));
    $weightPerMeter = getProductWeightPerMeterKg($productId, $iblockId);
    $width = floatval(getPropVal($iblockId, $productId, 'SHIRINA_RASCHET'));
    $onlyPieces = isOnlyPiecesProduct(getPropVal($iblockId, $productId, 'TOLKO_SHT'));
    $halfPieces = isHalfPiecesProduct(getPropVal($iblockId, $productId, 'TOLKO_SHT_I_0_5_SHT'));
    $basicSheet = isBasicSheetProduct($productId, $iblockId);
    $noLength = isNoLengthBasketProduct($productId, $iblockId);

    // Моток без длины: QUANTITY хранится в штуках
    if ($noLength) {
        $pieces = max(1, (int)round($metersQty));
        $pieceWeight = getProductPieceWeightKg($productId, $iblockId);

        return [
            'PIECES' => (string)$pieces,
            'AREA' => '',
            'AREA_UNIT' => '',
            'WEIGHT' => $pieceWeight > 0 ? formatBasketQtyNumber($pieces * $pieceWeight, 3) : '',
            'NO_LENGTH' => true,
        ];
    }

    if ($onlyPieces && $lengthPerPiece > 0) {
        $metersQty = snapOnlyPiecesMetersQuantity($metersQty, $lengthPerPiece);
    } elseif ($halfPieces && $lengthPerPiece > 0) {
        $metersQty = snapHalfPiecesMetersQuantity($metersQty, $lengthPerPiece);
    }

    $pieces = $lengthPerPiece > 0 ? $metersQty / $lengthPerPiece : null;
    $weight = $weightPerMeter > 0 ? $metersQty * $weightPerMeter : null;

    if ($width > 0) {
        $areaValue = $metersQty * $width;
        $areaUnit = 'м²';
    } else {
        $areaValue = $metersQty;
        $areaUnit = 'м';
    }

    $piecesFormatted = '';
    if ($pieces !== null) {
        $isSheet = isSheetProduct($width);
        $wholeSheetPieces = $isSheet && !$halfPieces && !$basicSheet;

        if ($onlyPieces) {
            $piecesFormatted = (string)max(1, (int)round($pieces));
        } elseif ($halfPieces) {
            $snappedPieces = snapHalfPiecesValue($pieces);
            $piecesFormatted = abs($snappedPieces - round($snappedPieces)) < 0.01
                ? (string)(int)round($snappedPieces)
                : formatBasketQtyNumber($snappedPieces, 1);
        } elseif ($basicSheet && $width > 0 && $lengthPerPiece > 0) {
            $piecesFormatted = formatBasketQtyNumber(
                snapBasicSheetPiecesByWidthMeter($pieces, $lengthPerPiece, $width),
                3
            );
        } elseif ($wholeSheetPieces) {
            $piecesFormatted = (string)max(1, (int)round($pieces));
        } else {
            $piecesFormatted = abs($pieces - round($pieces)) < 0.01
                ? (string)(int)round($pieces)
                : formatBasketQtyNumber($pieces, 2);
        }
    }

    return [
        'PIECES' => $piecesFormatted,
        'AREA' => formatBasketQtyNumber($areaValue, $width > 0 ? 3 : 2),
        'AREA_UNIT' => $areaUnit,
        'WEIGHT' => $weight !== null ? formatBasketQtyNumber($weight, 3) : '',
        'NO_LENGTH' => false,
    ];
}

function getSquareMeterSurchargePercent($sectionCode)
{
    if (isSquareMeterSection($sectionCode)) {
        return 10;
    }

    return null;
}

function metplusDebugNumber($value)
{
    if ($value === null || $value === '') {
        return '—';
    }

    $number = (float)str_replace(',', '.', (string)$value);
    $text = number_format($number, 2, '.', ' ');

    return rtrim(rtrim($text, '0'), '.');
}

/**
 * Разбор цены товара для отладки каталога: данные из 1С, галочки и что на что умножается.
 */
function metplusCatalogDebugFormulaHtml($productId, $iblockId, $sectionCode = '')
{
    $productId = (int)$productId;
    $iblockId = (int)$iblockId;
    $h = static function ($text) {
        return htmlspecialcharsbx((string)$text);
    };
    $n = 'metplusDebugNumber';

    $base = fetchCatalogPriceRow($productId, getBaseCatalogPriceTypeId());
    $perMeterRow = fetchCatalogPriceRow($productId, 17);
    $plusRow = fetchCatalogPriceRow($productId, 18);
    $basePrice = $base ? (float)$base['PRICE'] : null;
    $koeffRaw = getPropVal($iblockId, $productId, 'KOEFFITSENT_RASCHET');
    $koeff = (float)getCoefficientProduct($iblockId, $productId);
    $length = getPropVal($iblockId, $productId, 'DLINA_RASCHET');
    $width = getPropVal($iblockId, $productId, 'SHIRINA_RASCHET');

    $flags = [
        'KRATNO_1M_BEZ_NATSENKI' => 'Продажа кратно 1 м без наценки',
        'LIST_KRATNO_1_5M' => 'Лист кратно 1,5 м',
        'TOLKO_SHT' => 'Продажа только штуки',
        'TOLKO_SHT_I_0_5_SHT' => 'Продажа только шт и 0,5 шт',
        'SHT_M_VES_OT_1000_KG' => 'Продажа шт, м, вес от 1000 кг',
        'SHT_M_VES_OT500_KG' => 'Продажа шт, м, вес от 500 кг',
    ];
    $flagParts = [];
    foreach ($flags as $code => $label) {
        $value = trim((string)getPropVal($iblockId, $productId, $code));
        $on = $value !== '' && mb_strtolower($value) !== 'нет';
        $flagParts[] = '<span class="product-table_debug-flag' . ($on ? ' is-on' : '') . '">'
            . $h($label) . ': ' . ($on ? 'Да' : 'нет') . '</span>';
    }

    $has56 = productHasShtMVesSale($productId, $iblockId);
    $koeffForCalc = $koeff > 0 ? $koeff : 1.0;
    $perMeterCalc = $basePrice !== null ? round($basePrice * $koeffForCalc, 2) : null;
    $perKg = getProductPricePerKg($productId, $iblockId);

    $lines = [];
    $lines[] = '<b>Из 1С:</b> цена «1-1000» = ' . $n($basePrice) . ' ₽'
        . ' · Коэффициент_Расчет (вес 1 м, кг) = ' . ($koeffRaw === null || $koeffRaw === '' ? 'пусто → 1' : $n($koeffRaw))
        . ' · Длина_Расчет = ' . $n($length) . ' м'
        . ($width !== null && $width !== '' ? ' · Ширина_Расчет = ' . $n($width) . ' м' : '');
    $lines[] = '<b>Галочки:</b> ' . implode(' ', $flagParts);

    $meterLine = '<b>₽/м</b> = 1-1000 × Коэф = ' . $n($basePrice) . ' × ' . $n($koeffForCalc) . ' = <b>' . $n($perMeterCalc) . '</b>';
    if ($perMeterRow) {
        $meterLine .= ' · в базе PER_METER = ' . $n($perMeterRow['PRICE']);
    }
    $lines[] = $meterLine;

    if (isPricePerTonSection($sectionCode)) {
        $kgLine = '<b>₽/тонна</b> = 1-1000 × 1000 = ' . $n($basePrice) . ' × 1000 = <b>' . $n(getProductPricePerTonDisplay($productId)) . '</b>';
    } elseif (metplusIsLegacyCatalogIblock($iblockId) || $has56) {
        $kgLine = '<b>₽/кг</b>: стоит «Продажа шт, м, вес от 500 кг» или «от 1000 кг» → берём 1-1000 как есть = <b>' . $n($perKg) . '</b>';
    } else {
        $kgLine = '<b>₽/кг</b>: нет ни «Продажа шт, м, вес от 500 кг», ни «от 1000 кг» → 1-1000 × Коэф = ' . $n($basePrice) . ' × ' . $n($koeffForCalc) . ' = <b>' . $n($perKg) . '</b>';
        if ($koeffForCalc > 1) {
            $kgLine .= ' <span class="product-table_debug-warn">← это цена метра, а не кг</span>';
        }
    }
    $lines[] = $kgLine;

    $pieceWeight = getProductPieceWeightKg($productId, $iblockId);
    $lines[] = '<b>Вес шт</b> = Коэф × Ширина × Длина = ' . $n($koeffForCalc) . ' × '
        . ($width !== null && $width !== '' ? $n($width) : '1') . ' × ' . $n($length !== null && $length !== '' ? $length : 1)
        . ' = <b>' . $n($pieceWeight) . ' кг</b>';

    if ($plusRow) {
        $lines[] = '<b>Цена +%</b> в базе PER_METER_PLUS20 = ' . $n($plusRow['PRICE']);
    }

    return '<div class="product-table_debug-id">ID ' . $productId . ' · iblock ' . $iblockId . '</div>'
        . '<div>' . implode('</div><div>', $lines) . '</div>';
}

/**
 * Как сейчас можно заказывать товар в корзине. Порядок проверок тот же, что в basket_update.php и basket-qty.js.
 */
function metplusBasketDebugOrderMode(array $flagsOn, $length, $isSheet)
{
    if ($length <= 0) {
        return 'no_length';
    }
    if (isset($flagsOn['TOLKO_SHT'])) {
        return 'whole';
    }
    if (isset($flagsOn['TOLKO_SHT_I_0_5_SHT'])) {
        return 'half';
    }
    if (isset($flagsOn['SHT_M_VES_OT500_KG']) || isset($flagsOn['SHT_M_VES_OT_1000_KG'])) {
        return 'bulk';
    }
    if (isset($flagsOn['KRATNO_1M_BEZ_NATSENKI'])) {
        return 'meter';
    }

    return $isSheet ? 'sheet' : 'default';
}

/**
 * Подсказка для отладки корзины: шаг заказа, наценка и что отметить в 1С, чтобы её убрать.
 */
function metplusBasketDebugSurchargeHint($productId, $iblockId, array $flagsOn, $length, $width, $quantity, $baseUnit)
{
    $n = 'metplusDebugNumber';
    $isSheet = $width > 0;
    $mode = metplusBasketDebugOrderMode($flagsOn, $length, $isSheet);
    $piece = $isSheet ? 'лист' : 'штука';
    $minBulk = (int)getProductMinBulkWeightKgById($productId, $iblockId);
    $kratno = '«Продажа кратно 1 м без наценки»';

    $order = [
        'no_length' => 'только целыми штуками — в 1С не заполнена Длина_Расчет',
        'whole' => 'только целыми: 1 ' . $piece . ' = ' . $n($length) . ' м',
        'half' => 'с шагом 0,5 шт = ' . $n($length / 2) . ' м',
        'bulk' => 'до ' . $minBulk . ' кг — только целыми (1 ' . $piece . ' = ' . $n($length) . ' м), от ' . $minBulk . ' кг — '
            . ($isSheet ? 'кратно 1 м длины' : 'любой вес'),
        'meter' => $isSheet ? 'кратно 1 м длины листа' : 'целыми метрами (1, 2, 3 и так далее)',
        'sheet' => 'кратно 1 м длины листа',
        'default' => 'целыми метрами (1, 2, 3 и так далее)',
    ];

    if ($mode === 'no_length' || $mode === 'whole') {
        $surcharge = 'нет.';
    } elseif ($isSheet) {
        $surcharge = basicSheetSkipsIncompletePieceSurcharge($productId, $iblockId)
            ? 'нет, платятся только резы.'
            : (basicSheetHalfStepIsFree($productId, $iblockId)
                ? 'целые листы и половинки — без наценки; <span class="basket-debug__warn">+10% только на кусок сверх ровной половины</span> и на резку на 3+ куска.'
                : '<span class="basket-debug__warn">+10% на кусок листа и на резку на 3+ куска.</span> Чтобы убрать — отметить в 1С ' . $kratno . '.');
    } elseif (productAllowsFreeMeterCutting($productId, $iblockId)) {
        $surcharge = 'нет.';
    } else {
        $surcharge = '<span class="basket-debug__warn">+20% только на неполную штуку (остаток сверх целых ' . $n($length) . ' м).</span>'
            . ' Целые штуки — по цене за метр. Чтобы и остаток шёл без наценки — отметить в 1С ' . $kratno . '.';
    }

    return '<div class="basket-debug__hint"><b>Как можно заказать:</b> ' . $order[$mode] . '.<br><b>Наценка:</b> ' . $surcharge . '</div>';
}

/**
 * Все свойства 1С, которые управляют позицией в корзине: что стоит сейчас и что меняет.
 */
function metplusBasketDebugControlsHtml($productId, $iblockId, array $flagsOn, $length, $width)
{
    $n = 'metplusDebugNumber';
    $isSheet = $width > 0;
    $mode = metplusBasketDebugOrderMode($flagsOn, $length, $isSheet);
    $percent = $isSheet ? '+10%' : '+20%';
    $pieces = $isSheet ? 'листами' : 'штуками';
    $lengthText = $length > 0 ? ' по ' . $n($length) . ' м' : '';
    $halfText = $length > 0 ? ' = ' . $n($length / 2) . ' м' : '';
    $bulkText = static function ($min) use ($isSheet, $pieces, $lengthText) {
        return 'До ' . $min . ' кг — целыми ' . $pieces . $lengthText . ', от ' . $min . ' кг — '
            . ($isSheet ? 'кратно 1 м длины. Наценку +10% не убирает.' : 'любой вес. Без наценки +20%. Цена за кг в каталоге = 1-1000.');
    };

    // Какое свойство сейчас реально задаёт шаг заказа
    $activeCodes = [
        'whole' => ['TOLKO_SHT'],
        'half' => ['TOLKO_SHT_I_0_5_SHT'],
        'bulk' => [isset($flagsOn['SHT_M_VES_OT_1000_KG']) ? 'SHT_M_VES_OT_1000_KG' : 'SHT_M_VES_OT500_KG'],
        'meter' => ['KRATNO_1M_BEZ_NATSENKI'],
    ][$mode] ?? [];

    $modes = [
        'KRATNO_1M_BEZ_NATSENKI' => ['Продажа кратно 1 м без наценки', 'Заказ по 1 метру, без наценки ' . $percent . '. Неполная ' . ($isSheet ? 'часть листа' : 'штука') . ' = 1 рез.'],
        'TOLKO_SHT' => ['Продажа только штуки', 'Только целыми ' . $pieces . $lengthText . '. Наценки нет.'],
        'TOLKO_SHT_I_0_5_SHT' => ['Продажа только шт и 0,5 шт', 'Шаг пол-' . ($isSheet ? 'листа' : 'штуки') . $halfText . ', без наценки ' . $percent . '. По 1 метру заказать нельзя.'],
        'SHT_M_VES_OT500_KG' => ['Продажа шт, м, вес от 500 кг', $bulkText(500)],
        'SHT_M_VES_OT_1000_KG' => ['Продажа шт, м, вес от 1000 кг', $bulkText(1000)],
    ];

    $row = static function ($name, $value, $isOn, $text) {
        return '<div class="basket-debug__ctl' . ($isOn ? ' is-on' : '') . '"><span class="basket-debug__ctl-name">' . $name
            . '</span><span class="basket-debug__ctl-value">' . $value . '</span><span>' . $text . '</span></div>';
    };

    $html = '<div class="basket-debug__ctl-title">Как продаётся — отметить в 1С одно свойство</div>';
    foreach ($modes as $code => [$name, $text]) {
        $isOn = isset($flagsOn[$code]);
        if ($isOn && $activeCodes && !in_array($code, $activeCodes, true)) {
            $text .= ' <span class="basket-debug__warn">Шаг заказа сейчас задаёт ' . $flagsOn[$activeCodes[0]] . ' — оно главнее.</span>';
        }
        $html .= $row($name, $isOn ? 'Да' : 'нет', $isOn, $text);
    }
    $isOn = isset($flagsOn['LIST_KRATNO_1_5M']);
    $html .= $row('Продажа лист кратно 1,5 м', $isOn ? 'Да' : 'нет', $isOn, $isSheet
        ? 'Целые листы и половинки (0,5 листа) — без наценки. Кусок сверх ровной половины — +10%. Заказ кратно 1 м длины.'
        : 'Только для листов: у этого товара ничего не меняет.');

    $html .= '<div class="basket-debug__ctl-title">Резка</div>';
    $isOn = isset($flagsOn['_7_POSHTUCHNYY_TOVAR_NE_REZHEM']);
    $html .= $row('Поштучный товар, не режем', $isOn ? 'Да' : 'нет', $isOn, 'Убирает кнопку «Хочу порезку».');
    foreach (['REZKA_GAZ_RASCHET' => ['Резка_Газ_Расчет', 'газовой'], 'REZKA_ABRAZIV_RASCHET' => ['Резка_Абразив_Расчет', 'абразивной']] as $code => [$name, $type]) {
        $value = (float)getPropVal($iblockId, $productId, $code);
        $html .= $row($name, $value > 0 ? $n($value) . ' ₽' : 'пусто', $value > 0, 'Цена одного реза ' . $type . ' резкой. Если обе цены пустые — резки нет.');
    }

    $html .= '<div class="basket-debug__ctl-title">Цена, размеры и вес</div>';
    $price = fetchCatalogPriceRow($productId, getBaseCatalogPriceTypeId());
    $koeff = (float)getCoefficientProduct($iblockId, $productId);
    $html .= $row('Цена 1-1000', $price ? $n($price['PRICE']) . ' ₽' : 'пусто', (bool)$price, 'От неё считаются все цены.');
    $html .= $row('Коэффициент_Расчет', $koeff > 0 ? $n($koeff) : 'пусто', $koeff > 0, 'Цена за ' . ($isSheet ? 'м²' : 'метр') . ' = 1-1000 × коэффициент. От него же считается вес. Пусто = 1.');
    $html .= $row('Длина_Расчет', $length > 0 ? $n($length) . ' м' : 'пусто', $length > 0, 'Длина одной штуки. Пусто — продаётся только штуками по цене 1-1000.');
    $html .= $row('Ширина_Расчет', $isSheet ? $n($width) . ' м' : 'пусто', $isSheet, 'Заполнена — товар считается листом: м² вместо метров, наценка +10% вместо +20%.');

    return '<div class="basket-debug__ctls">' . $html . '</div>';
}

/**
 * Разбор цены позиции корзины для отладки: по какой ветке считается и что на что умножается.
 */
function metplusBasketDebugFormulaHtml($productId, $quantity, $basketPrice, $planText = '')
{
    $productId = (int)$productId;
    $quantity = (float)$quantity;
    $basketPrice = (float)$basketPrice;
    $iblockId = metplusCatalogIblockId();
    $n = 'metplusDebugNumber';
    $h = static function ($text) {
        return htmlspecialcharsbx((string)$text);
    };

    $p16 = fetchCatalogPriceRow($productId, getBaseCatalogPriceTypeId());
    $p17 = fetchCatalogPriceRow($productId, 17);
    $p18 = fetchCatalogPriceRow($productId, 18);
    $koeff = getPropVal($iblockId, $productId, 'KOEFFITSENT_RASCHET');
    $length = (float)getLengthProduct($iblockId, $productId);
    $width = getProductSheetWidthMeters($productId, $iblockId);
    $isSheet = $width > 0;

    $flagNames = [
        'KRATNO_1M_BEZ_NATSENKI' => 'Продажа кратно 1 м без наценки',
        'LIST_KRATNO_1_5M' => 'Продажа лист кратно 1,5 м',
        'TOLKO_SHT' => 'Продажа только штуки',
        'TOLKO_SHT_I_0_5_SHT' => 'Продажа только шт и 0,5 шт',
        'SHT_M_VES_OT_1000_KG' => 'Продажа шт, м, вес от 1000 кг',
        'SHT_M_VES_OT500_KG' => 'Продажа шт, м, вес от 500 кг',
        '_7_POSHTUCHNYY_TOVAR_NE_REZHEM' => 'Поштучный товар, не режем',
    ];
    $flagsOn = [];
    foreach ($flagNames as $code => $label) {
        if (isOnlyPiecesProduct(getPropVal($iblockId, $productId, $code))) {
            $flagsOn[$code] = '«' . $label . '»';
        }
    }

    $lines = [];
    $lines[] = '<b>Из 1С:</b> 1-1000 = ' . $n($p16['PRICE'] ?? null) . ' ₽'
        . ' · Коэффициент_Расчет = ' . ($koeff === null || $koeff === '' ? 'пусто' : $n($koeff))
        . ' · Длина_Расчет = ' . ($length > 0 ? $n($length) . ' м' : 'пусто')
        . ($isSheet ? ' · Ширина_Расчет = ' . $n($width) . ' м' : '')
        . ' · Цена за ' . ($isSheet ? 'м²' : 'метр') . ' = ' . $n($p17['PRICE'] ?? null)
        . ($isSheet
            ? ' · Цена +10% (кусок листа) = ' . $n(round((float)($p17['PRICE'] ?? 0) * 1.1, 2)) . ' <span class="basket-debug__muted">(цена «+20%» из 1С = ' . $n($p18['PRICE'] ?? null) . ' для листов не используется)</span>'
            : ' · Цена +20% = ' . $n($p18['PRICE'] ?? null));

    if (!isCustomPrice($iblockId, $productId)) {
        $lines[] = '<b>Расчёт:</b> длины нет → продаём штуками по цене 1-1000: '
            . $n($quantity) . ' шт × ' . $n($p16['PRICE'] ?? null) . ' = <b>' . $n($quantity * (float)($p16['PRICE'] ?? 0)) . ' ₽</b>';
    } elseif ($isSheet && isBasicSheetProduct($productId, $iblockId)) {
        $b = buildBasicSheetPositionBreakdown($productId, $quantity, $iblockId, (string)$planText);
        if ($b) {
            $m2 = static function ($meters) use ($width) {
                return (float)$meters * $width;
            };
            $base = (float)$b['BASE_UNIT'] / $width;
            $plus = (float)$b['SURCHARGE_UNIT'] / $width;
            $fullArea = $length * $width;
            $incompleteAtBase = max(0, $quantity - $b['UNCUT_METERS'] - $b['SIMPLE_METERS'] - $b['COMPLEX_METERS'] - $b['INCOMPLETE_METERS']);
            $lines[] = '<b>Лист</b> ' . $n($width) . ' × ' . $n($length) . ' м = ' . $n($fullArea) . ' м² · в корзине '
                . $n($m2($quantity)) . ' м² = ' . $n($length > 0 ? $quantity / $length : 0) . ' листа';
            $parts = [];
            if ($b['UNCUT_METERS'] > 0.0001) {
                $parts[] = 'целые листы ' . $n($m2($b['UNCUT_METERS'])) . ' м² × ' . $n($base) . ' = ' . $n($m2($b['UNCUT_METERS']) * $base);
            }
            if ($b['SIMPLE_METERS'] > 0.0001) {
                $parts[] = 'резанные пополам ' . $n($m2($b['SIMPLE_METERS'])) . ' м² × ' . $n($base) . ' = ' . $n($m2($b['SIMPLE_METERS']) * $base);
            }
            if ($b['COMPLEX_METERS'] > 0.0001) {
                $unit = $b['HAS_SURCHARGE'] ? $plus : $base;
                $parts[] = 'резанные на 3+ куска ' . $n($m2($b['COMPLEX_METERS'])) . ' м² × ' . $n($unit)
                    . ($unit > $base ? ' (+10%)' : '') . ' = ' . $n($m2($b['COMPLEX_METERS']) * $unit);
            }
            if ($b['INCOMPLETE_METERS'] > 0.0001) {
                $parts[] = 'кусок листа ' . $n($m2($b['INCOMPLETE_METERS'])) . ' м² × ' . $n($plus)
                    . ' (+10%) = ' . $n($m2($b['INCOMPLETE_METERS']) * $plus);
            }
            if ($incompleteAtBase > 0.0001) {
                $parts[] = (basicSheetHalfStepIsFree($productId, $iblockId) ? 'пол-листа без наценки ' : 'кусок листа без наценки ') . $n($m2($incompleteAtBase)) . ' м² × ' . $n($base) . ' = ' . $n($m2($incompleteAtBase) * $base);
            }
            $lines[] = '<b>Металл:</b> ' . implode(' + ', $parts) . ' = <b>' . $n($b['METAL_SUM']) . ' ₽</b>';
            $cutsCount = (int)($b['ANALYSIS']['totalCuts'] ?? 0) + ($b['INCOMPLETE_METERS'] + $incompleteAtBase > 0.0001 ? 1 : 0);
            $lines[] = '<b>Резы:</b> ' . ($b['CUTS_FEE'] > 0.0001
                ? $cutsCount . ' рез. = <b>' . $n($b['CUTS_FEE']) . ' ₽</b>' . ($b['INCOMPLETE_METERS'] + $incompleteAtBase > 0.0001 ? ' (отрезать кусок от целого листа = 1 рез обязательно)' : '')
                : 'нет');
            $areaTotal = $m2($quantity);
            $lines[] = '<b>В строке:</b> металл <b>' . $n($b['METAL_SUM']) . ' ₽</b>'
                . ' → цена в колонке = ' . $n($b['METAL_SUM']) . ' ÷ ' . $n($areaTotal) . ' м² = <b>' . $n($areaTotal > 0 ? $b['METAL_SUM'] / $areaTotal : 0) . ' ₽/м²</b>.'
                . ($b['CUTS_FEE'] > 0.0001 ? ' Резы ' . $n($b['CUTS_FEE']) . ' ₽ в сумму строки не входят — они внизу в «Резка» и «Итого с резкой».' : '');
            $lines[] = '<span class="basket-debug__muted">Правило: целый лист — по цене за м²; кусок листа — +10% и 1 рез; '
                . 'резка на 3+ куска — +10% на резанные листы. Без наценок, если стоит «Продажа только шт и 0,5 шт» или «Продажа кратно 1 м без наценки».</span>';
        }
    } else {
        $baseUnit = $p17 ? (float)$p17['PRICE'] : (float)($p16['PRICE'] ?? 0) * (float)getCoefficientProduct($iblockId, $productId);
        $unitName = $isSheet ? 'м²' : 'м';
        $qtyShown = $isSheet ? $quantity * $width : $quantity;
        $step = getPipeMeterSurchargeStepMeters($length);
        $free = productAllowsFreeMeterCutting($productId, $iblockId);
        if (!$free && quantityNeedsMeterSurcharge($quantity, $step)) {
            $plusUnit = $p18 ? (float)$p18['PRICE'] : round($baseUnit * 1.2, 2);
            $split = splitQuantityForPieceSurcharge($quantity, $step);
            $k = $isSheet ? $width : 1;
            $wholeQty = $split['base_meters'] * $k;
            $restQty = $split['surcharge_meters'] * $k;
            $parts = [];
            if ($wholeQty > 0.0001) {
                $parts[] = 'целые ' . $n($split['base_steps']) . ' шт = ' . $n($wholeQty) . ' ' . $unitName . ' × ' . $n($baseUnit) . ' = ' . $n($wholeQty * $baseUnit);
            }
            $parts[] = 'неполная штука ' . $n($restQty) . ' ' . $unitName . ' × ' . $n($plusUnit) . ' (+20%) = ' . $n($restQty * $plusUnit);
            $lines[] = '<b>Расчёт:</b> ' . $n($quantity) . ' м не делится на длину штуки ' . $n($length) . ' м → '
                . implode(' + ', $parts) . ' = <b>' . $n($wholeQty * $baseUnit + $restQty * $plusUnit) . ' ₽</b>';
        } else {
            $why = $free ? 'наценки +20% нет (см. свойства ниже)' : 'метраж кратен длине штуки ' . $n($length) . ' м';
            $lines[] = '<b>Расчёт:</b> ' . $why . ' → ' . $n($qtyShown) . ' ' . $unitName . ' × ' . $n($baseUnit)
                . ' = <b>' . $n($qtyShown * $baseUnit) . ' ₽</b>';
        }
        if (!productForbidsBasketCutting($productId, $iblockId) && getProductCuttingServices($productId)) {
            $analysis = analyzeBasicSheetCuttingPlan((string)$planText, $productId);
            $cutPrice = 0.0;
            foreach (getProductCuttingServices($productId) as $service) {
                $cutPrice = (float)($service['VALUE'] ?? 0);
                if ($cutPrice > 0) {
                    break;
                }
            }
            $hasRemnant = hasIncompletePieceCut($quantity, $length);
            $cutsCount = (int)$analysis['totalCuts'] + ($hasRemnant ? 1 : 0);
            $cutsFee = (float)$analysis['cutsFee'] + ($hasRemnant ? (float)($analysis['incompleteCutPrice'] ?? $cutPrice) : 0);
            $lines[] = '<b>Резы:</b> <b data-entity="debug-cuts">'
                . ($cutsCount > 0 ? $n($cutsFee) . ' ₽ (' . $cutsCount . ' рез.)' : 'нет') . '</b>. '
                . 'Отрезать неполную от целой штуки = 1 рез, каждый следующий рез на куски = ещё 1. '
                . 'В сумму строки не входит, добавляется внизу в «Резка» и «Итого с резкой».';
        }
    }

    $lines[] = metplusBasketDebugSurchargeHint($productId, $iblockId, $flagsOn, $length, $width, $quantity, (float)($p17['PRICE'] ?? 0));
    $lines[] = metplusBasketDebugControlsHtml($productId, $iblockId, $flagsOn, $length, $width);

    $lines[] = '<span class="basket-debug__muted">Bitrix хранит: цена ' . $n($basketPrice) . ' ₽ за '
        . ($isSheet ? 'пог. м длины листа' : ($length > 0 ? 'м' : 'шт')) . ' × ' . $n($quantity) . ' = ' . $n($basketPrice * $quantity) . ' ₽</span>';

    return '<div class="basket-debug__id">ID ' . $h($productId) . '</div><div>' . implode('</div><div>', $lines) . '</div>';
}

function formatCatalogColumnHeaderHtml($title, $unit = '')
{
    $title = trim((string)$title);
    $unit = trim((string)$unit);
    $html = '<span class="product-table_th-title">' . $title . '</span>';
    if ($unit !== '') {
        $html .= '<span class="product-table_th-unit">' . $unit . '</span>';
    }

    return $html;
}

function formatCatalogPriceHeaderHtml($priceName, $xmlId, $isSquareMeter, $sectionCode = '')
{
    $xmlId = (string)$xmlId;
    $priceName = (string)$priceName;
    $isPlusPrice = $xmlId === 'PER_METER_PLUS20' || strpos($priceName, '+') !== false;

    if ($xmlId === 'PRICE_PER_KG') {
        $label = isPricePerTonSection($sectionCode) ? '₽ / тонна' : '₽ / кг';
        $html = formatCatalogColumnHeaderHtml($label);
        $formula = isPricePerTonSection($sectionCode)
            ? '1-1000 × 1000'
            : '1-1000, если «Продажа шт, м, вес от 500/1000 кг»; иначе 1-1000 × Коэф.';

        return $html . '<span class="product-table_th-formula">' . $formula . '</span>';
    }

    if ($xmlId === 'PER_METER') {
        if ($isSquareMeter) {
            return '<span class="product-table_th-title"><span class="price-header">₽ / м<sup>2</sup></span></span>';
        }

        if (isPricePerPieceSection($sectionCode)) {
            return formatCatalogColumnHeaderHtml('₽ / шт');
        }

        $html = formatCatalogColumnHeaderHtml('₽ / м');

        return $html . '<span class="product-table_th-formula">1-1000 × Коэф.</span>';
    }

    if ($isPlusPrice) {
        $surcharge = $isSquareMeter ? getSquareMeterSurchargePercent($sectionCode) : 20;
        if ($isSquareMeter) {
            $coef = $surcharge
                ? ' <span class="price-header__coef">+' . $surcharge . '%</span>'
                : '';

            return '<span class="product-table_th-title"><span class="price-header">₽ / м<sup>2</sup>' . $coef . '</span></span>';
        }

        return formatCatalogColumnHeaderHtml(
            htmlspecialcharsbx($priceName !== '' ? $priceName : '₽ / м +20%')
        );
    }

    if ($isSquareMeter) {
        return '<span class="product-table_th-title"><span class="price-header">₽ / м<sup>2</sup></span></span>';
    }

    return formatCatalogColumnHeaderHtml(htmlspecialcharsbx($priceName));
}

/**
 * Нормализация российского номера: только цифры, 11 символов, начинается с 7.
 */
function normalizeRuPhoneDigits($phone)
{
    $digits = preg_replace('/\D+/', '', (string)$phone);
    if ($digits === '') {
        return '';
    }

    if (strlen($digits) === 11 && $digits[0] === '8') {
        $digits = '7' . substr($digits, 1);
    }

    if (strlen($digits) === 10) {
        $digits = '7' . $digits;
    }

    return $digits;
}

function isValidRuPhone($phone)
{
    $digits = normalizeRuPhoneDigits($phone);

    return (bool)preg_match('/^7\d{10}$/', $digits);
}

function isOrderPhoneField(array $field)
{
    if (!empty($field['IS_PHONE']) && $field['IS_PHONE'] === 'Y') {
        return true;
    }

    if (!empty($field['CODE']) && $field['CODE'] === 'PHONE') {
        return true;
    }

    return false;
}