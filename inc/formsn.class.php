<?php

/**
 * Serial number field on GLPI 11 native Forms (self-service / service catalog).
 */
class PluginAuchanequipmentFormsn
{
    /**
     * Client config for form renderer SN UI.
     *
     * @return array{
     *   enabled: bool,
     *   monitoredIds: list<int>,
     *   forcedShow: bool,
     *   checkUrl: string,
     *   labels: array<string, string>
     * }
     */
    public static function getClientConfig(int $formsId = 0): array
    {
        global $CFG_GLPI;

        $monitored = PluginAuchanequipmentSncategory::getMonitoredCategoryIds();
        $forcedIds = $formsId > 0 ? self::getForcedMonitoredCategoryIdsForForm($formsId) : [];

        // GLPI 11: plugin URLs always use the /plugins/{key} prefix (even for marketplace installs).
        $root = rtrim((string) ($CFG_GLPI['root_doc'] ?? ''), '/');
        $pluginRoot = $root . '/plugins/auchanequipment';

        return [
            'enabled'      => $monitored !== [],
            'monitoredIds' => $monitored,
            'forcedShow'   => $forcedIds !== [],
            'pluginRoot'   => $pluginRoot,
            'checkUrl'     => $pluginRoot . '/sncheck.php',
            'configUrl'    => $pluginRoot . '/ajax/snconfig.php',
            'labels'       => [
                'serial'              => __('Serial number', 'auchanequipment'),
                'check'               => __('Check', 'auchanequipment'),
                'mandatory'           => __('Serial number is mandatory for this category.', 'auchanequipment'),
                'notFound'            => PluginAuchanequipmentComputersn::getNotFoundMessage(),
                'equipmentIdentified' => __('Equipment identified', 'auchanequipment'),
                'labelType'           => __('Type', 'auchanequipment'),
                'labelName'           => __('Name', 'auchanequipment'),
                'labelModel'          => __('Model', 'auchanequipment'),
                'labelLocation'       => __('Location', 'auchanequipment'),
            ],
        ];
    }

    /**
     * Forms whose ticket destination uses a fixed monitored ITIL category
     * (no category question on the form) still require the SN field.
     *
     * @return list<int>
     */
    public static function getForcedMonitoredCategoryIdsForForm(int $formsId): array
    {
        if ($formsId <= 0 || !class_exists(\Glpi\Form\Form::class, false)) {
            return [];
        }

        try {
            $form = new \Glpi\Form\Form();
            if (!$form->getFromDB($formsId)) {
                return [];
            }

            $forced = [];
            foreach ($form->getDestinations() as $destination) {
                $concrete = $destination->getConcreteDestinationItem();
                if (!$concrete instanceof \Glpi\Form\Destination\FormDestinationTicket) {
                    continue;
                }

                $field = new \Glpi\Form\Destination\CommonITILField\ITILCategoryField();
                $fieldConfig = $field->getConfig($form, $destination->getConfig());
                if (!$fieldConfig instanceof \Glpi\Form\Destination\CommonITILField\ITILCategoryFieldConfig) {
                    continue;
                }

                $strategies = $fieldConfig->getStrategies();
                $strategy = is_array($strategies) ? current($strategies) : null;
                if ($strategy !== \Glpi\Form\Destination\CommonITILField\ITILCategoryFieldStrategy::SPECIFIC_VALUE) {
                    continue;
                }

                $catId = (int) $fieldConfig->getSpecificITILCategoryID();
                if (PluginAuchanequipmentSncategory::isMonitored($catId)) {
                    $forced[] = $catId;
                }
            }

            return array_values(array_unique($forced));
        } catch (Throwable) {
            return [];
        }
    }
}
