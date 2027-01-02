<?php

namespace App\Classes\Character\RunnerItemConfig;

final class SkandiHair extends CharacterHair
{
    public const DEFAULT_STYLE = '3A02599439B6568DBBEF906DC48FFBEE'; // Loose Waves

    public const DEFAULT_COLOR = '77A5EF6E13FB5E01BCD00C636846F361'; // Blond

    public const STYLES = [
        self::DEFAULT_STYLE,                // RN_SKANDI_Hairstyle_LooseWaves_Item
        '1FFF498102585678A12E791B386DEEA4', // RN_SKANDI_Hairstyle_Bob_Item
        '2944D319BFDF5D0B87AD3CECFF943CCF', // RN_SKANDI_Hairstyle_HalfUp_Item
        '1F360716E7D654C6BC55F2E99149C0B2', // RN_SKANDI_Hairstyle_SideBraid_Item
        '8449FC8D64845047874F27825C47C533', // RN_SKANDI_Hairstyle_Ponytail_Item
        '0264FFC2612D58B7AF3E3A27DF181A32', // RN_SKANDI_Hairstyle_Undercut_Item
    ];
}
