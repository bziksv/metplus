<?
if(!defined("B_PROLOG_INCLUDED")||B_PROLOG_INCLUDED!==true)die();
/**
 * @var array $arParams
 * @var array $arResult
 */
?>

<?if(!empty($arResult["ERROR_MESSAGE"]))
{
	foreach($arResult["ERROR_MESSAGE"] as $v)
		ShowError($v);
}
?>

<form action="<?=POST_FORM_ACTION_URI?>" method="POST" enctype="multipart/form-data" class="static-form">
    <?=bitrix_sessid_post()?>
    <div class="row">
        <? foreach($arResult['USER_FIELD'] as $field):
            if($field['PROPERTY_TYPE'] == "F")
                continue;
            ?>
        <div class="col-sm-6">
            <div class="form-group">
                <input type="<?=($field['CODE'] == 'PHONE') ? 'tel' : 'text'?>"
                       class="form-input"
                       name="<?=$field['CODE']?>"
                       value="<?=$arResult[$field['CODE']]?>"
                       placeholder="<?=$field['NAME']?> <?if($field['IS_REQUIRED'] == "Y"):?>*<?endif?>"
                       <?if($field['IS_REQUIRED'] == "Y"):?>required<?endif?>
                >
            </div>
        </div>
        <? endforeach; ?>
    </div>
    <div class="form-group">
        <textarea name="PREVIEW_TEXT" class="form-textarea" placeholder="Краткое описание к резюме*" required><?=$arResult['PREVIEW_TEXT']?></textarea>
    </div>

    <div class="form-group privacy-policy-text" style="margin-top: 10px;">
        <?php require $_SERVER['DOCUMENT_ROOT'] . '/include/legal/form-consent-notice.php'; ?>
    </div>

    <?php if (($arParams["USE_CAPTCHA"] ?? "N") === "Y"): ?>
    <div class="form-group form-captcha">
        <input type="hidden" name="captcha_sid" value="<?=$arResult["capCode"]?>">
        <div class="form-captcha__row">
            <img src="/bitrix/tools/captcha.php?captcha_sid=<?=$arResult["capCode"]?>" width="180" height="40" alt="CAPTCHA">
            <input type="text"
                   class="form-input"
                   name="captcha_word"
                   maxlength="50"
                   value=""
                   required
                   autocomplete="off"
                   placeholder="Код с картинки*">
        </div>
    </div>
    <?php endif; ?>

    <div class="row form-static_footer">
        <? foreach($arResult['USER_FIELD'] as $field):
        if($field['PROPERTY_TYPE'] == "F"):
        ?>
        <div class="col-sm-6">
            <label class="input-file">
                <span class="input-file_icon glipf-paper-clip"></span>
                <span class="button">
                    <input type="file" name="<?=$field['CODE']?>" multiple="" class="requiredField callback-file" onchange="this.parentNode.nextSibling.value = this.value" tabindex="0">
                </span><input class="input-file-text" placeholder="<?=$field['NAME']?>">
            </label>
        </div>
        <?
        endif;
        endforeach; ?>
        <div class="col-sm-6 static-form_right-column">
            <input type="hidden" name="PARAMS_HASH" value="<?=$arResult["PARAMS_HASH"]?>">
            <input type="submit" name="submit" value="Выслать резюме" class="form-static_submit-btn form-static_submit-btn--mod main-btn">
        </div>
    </div>
</form>
