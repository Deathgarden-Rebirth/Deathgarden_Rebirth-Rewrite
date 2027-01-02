<?php

namespace App\Classes\Character\RunnerItemConfig;

final class DeadfallHair extends CharacterHair
{
    public const DEFAULT_STYLE = '7A592BFC20D35C7D8D67C95B4927F2D5'; // Braid

    public const DEFAULT_COLOR = '9FB265EA280250E3999FA9A31D02A6F9'; // Brown

    public const STYLES = [
        '4695EB6F46E25AC7AB6837178BFFAC72', // RN_RUNNER_Hair_VeryShort_Item
        '35C86789377F59B89641E6EC4C11F39B', // RN_RUNNER_Hair_Short_Item
        'E1505D49A88455C5BD296435C3DED094', // RN_RUNNER_Hair_Punk_Item
        self::DEFAULT_STYLE,                // RN_RUNNER_Hair_Braid_Item
        'C0F441B91C7950FE9837EDDE58846CCA', // RN_RUNNER_Hair_Bun_Item
        '50A25D3AD20956E7A0CF5B9995BD657E', // RN_RUNNER_Hair_Afro_Item
    ];
}
