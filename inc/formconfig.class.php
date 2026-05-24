<?php

/**
 * Hard-coded GLPI Form (self-service) identifiers - adjust here if the form changes.
 */
class PluginAuchanequipmentFormconfig
{
    /** Administration → Forms → report issue form (/Form/Render/1) */
    public const REPORT_FORM_ID = 1;

    /** Serial number question (data-glpi-form-renderer-id / answers_X) */
    public const SN_QUESTION_ID = 17;

    /** ITIL category question on the same form (answers_X); 0 = use ticket itilcategories_id only */
    public const CATEGORY_QUESTION_ID = 0;

    /** Asset / User devices dropdown (data-glpi-form-renderer-id="3") */
    public const ASSET_QUESTION_ID = 3;

    public static function getReportFormId(): int
    {
        return self::REPORT_FORM_ID;
    }

    public static function getSnQuestionId(): int
    {
        return self::SN_QUESTION_ID;
    }

    public static function getCategoryQuestionId(): int
    {
        return self::CATEGORY_QUESTION_ID;
    }

    public static function getAssetQuestionId(): int
    {
        return self::ASSET_QUESTION_ID;
    }

    public static function getNotFoundMessage(): string
    {
        return PluginAuchanequipmentComputersn::getNotFoundMessage();
    }
}
