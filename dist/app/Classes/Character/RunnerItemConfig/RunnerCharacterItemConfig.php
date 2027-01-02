<?php

namespace App\Classes\Character\RunnerItemConfig;

use App\Classes\Character\CharacterItemConfig;
use App\Classes\Character\HunterItemConfig\HunterEmblems;

/**
 * Runner (prototype Scavenger): OG Rookie (Legacy) model, Slow Bolt / Stamina Buff vambrace, Rally / Surveyor bonuses, Sawbones-based perks.
 */
class RunnerCharacterItemConfig extends CharacterItemConfig
{
    protected static string $characterId = '887D5078E5F63A033CA461E2576436BC';

    // Sawbones' default perks, with Transfusion (RN_Perk_Transfusion_001) in place of Underfoot and
    // Vanishing Act (RN_Perk_VanishingAct_001) in place of Treasure Hunter
    protected static array $defaultEquippedPerks = [
        '3F0F7FEA92EFDB1C19E0AF3B94E69FC8',
        'EA847D638A3230A542DCD94B248FF8AE',
    ];

    // RN_Weapon_SpeedDebuff_T3 (Slow Bolt)
    protected static array $defaultEquippedWeapons = [
        'FB451C6548B09083C206BDA0287EDAE0',
    ];

    // RN_FOG_SMOKE_*_OGRookie_Item: Rookie (Legacy) head, upper body, lower body, vambrace + No Emblem
    protected static array $defaultEquipment = [
        '5E9C4E036A3A873BC3B5D7C3550525FF',
        'BD9C3B4A6B280C24B98CD25700DA05DC',
        '7D63FF0CD2676F477BB77B0C909178BD',
        '99978DEB29FE1B07D7A5451BBD2106CF',
        // HT_DEFT_001_Logo000: No Emblem (Emblem slot, the only emblem in the live catalog)
        HunterEmblems::DEFAULT_EMBLEM,
    ];

    protected static array $defaultCustomizations = HunterEmblems::OWNED;

    protected static ?string $hair = DeadfallHair::class;

    // RN_Bonus_Rally (in place of Quick Rescue), RN_Bonus_Surveyor (in place of Residual Vitality)
    protected static array $defaultEquippedBonuses = [
        '025C87CE056D99889EFADA4FE367A79E',
        '4FCC00267539921E397E361DA42E31DB',
    ];

    protected static array $defaultEquippedPowers = [
        'C8AF3D534973F82FADBB40BDA96F9DCD',
    ];

    // Sawbones perks, with Backtrace (RN_Perk_Backtrace_001..010) in place of Splash,
    // Vanishing Act (RN_Perk_VanishingAct_001..010) in place of Treasure Hunter,
    // Bulwark (RN_Perk_Bulwark_001..010) in place of Security Blanket,
    // Salvage (RN_Perk_Salvage_001..010) in place of Herd Mentality,
    // Transfusion (RN_Perk_Transfusion_001..010) in place of Underfoot and
    // Pacemaker (RN_Perk_Pacemaker_001..010) in place of Friends For Life
    protected static array $additionalPerks = [
        '2AF0F38E9AA1EEB2251CD3C9B5694B07',
        '2EDE30E9D53F0258A121EB27A06E513F',
        '52DBA495E381B258D4B75F9FF3E9251D',
        '956C47DB296C8DB79331D156129F9CF2',
        'D57C99B59F53BA0A68BBFF80AFFA05F3',
        '31132E291A4E9CD1C553B73E3AC975EC',
        'B17AE6100529EA4BB14AC511894310EF',
        '34DEFB82148372F2CEBF948363B05DF0',
        '6A0F216A054440DCFEADF1B313C5F3B2',
        '1351997E0564DB6B56B78A7FE64A7AC3',
        'F17A128902284F6D8E2DEABF13576C6F',
        '50FE1B190B254D56B899688134D1C357',
        '8E4734B3D0334E54957FAE0421639872',
        '14FE627D710E453AB73A9C1F1F44A914',
        'EECD6A7620E044A9B14FE9DEBD24A99C',
        '1EA059533AC149ABB9E88AF353C9DA78',
        'E686F2FA4AEE4D0AB3FAEDB183C6F11A',
        'EA923183F3A147F3A1431365CF8D14FC',
        '2FFF26043875419A9C9B1AD28F7EEE25',
        'C38B5A57CEEC4EE19F5F1F7C84023CE3',
        'EA847D638A3230A542DCD94B248FF8AE',
        '126BAB3F0BE206F70EAADE17F471E51A',
        '40CFB15E00207355875A05BEDE68BF0E',
        '9E1A1B177AF161564471A025D046CA07',
        '4D494C2D13039CCE7FBEA152682B6262',
        'DBBBA3034675B1F5F5119B61D046F971',
        '881AAD8927E9D6B116103498B83A187C',
        'FFCC3478787C935439FFD60BF79A5C6C',
        'EC31E092195422F66DE9A04242481B1A',
        'C3B3179F54C9FDDC44B0201797B5150C',
        'F5B1C0AADCB833BC8C76E57A048704F1',
        'E9D8AB465349317556C25B0549317667',
        '9B8E5F349D7FED5D7A9714FCD8895804',
        '444A32FD7E8383EEBB95D3780FC6DA61',
        '352ADE9E46BAD15DA0AA6F164636C9D6',
        '7AE77D2A97545B6F4291CD62ED4BD409',
        '48B5FE8790D2CE0CAF09905B3498744E',
        '5DBAC46487B7F633725D377EDC5898A9',
        '42E375BD697EFE7067913CDA5AAA21D8',
        '277CB15E38394C96BED4EC408D6BC32D',
        '1A9E03720A2138B787971AEADB5894EA',
        '67B32669CD3BBE6650D339D6DA66D5F7',
        'C5E9998D2D311C468BB0DFAC5170B7EF',
        '1ADB9A53AC8E875A48D6DC2EFE3C6FC2',
        '731F1C36FD406E5D954F5E407C50CCB8',
        '71A8228EB355C10E945691E1ED3331BE',
        'B30B33B56AF303E9108B3CCF4CB7DDE7',
        'FD8538C72A7708C11B47B0922163733C',
        'B5F63A192602CD3112850879381EFA31',
        '912A2220D6CA46605ACD945FA41C02C6',
        '3F0F7FEA92EFDB1C19E0AF3B94E69FC8',
        '0BEC990D4D2D307798E4EA7B3901E97D',
        '25E3CA5520BF9D0F5B26FDC7FBFAE5B2',
        '1E421B969A0D3BBAE707D1DF88A79AEC',
        '02CDD8CC6947CF34697269D67E4693FB',
        'DA3C8D84BF8955B2BF7CDC0FE09C158D',
        '9D20B640C87E1B1A45F6861A932E5F99',
        '51DD3E7831352F9F54FC8D9BDCF6770E',
        '83DCDBF29744605A3B01AC7FEEAACBE2',
        '015A52009A685C082B0FFEF98A4CF94B',
    ];

    // Slow Bolt levels 1-9 (RN_Weapon_SpeedDebuff_001..009) and level 10 (RN_Weapon_SpeedDebuff_T3),
    // Power Up levels 1-9 (RN_Weapon_StaminaBuff_Lv01..Lv09) and level 10 (RN_Weapon_StaminaBuff_001)
    protected static array $additionalWeapons = [
        '99CA434C474C0E5D0CAADEA48A263FFA', // RN_Weapon_SpeedDebuff_001
        '41BD8DD8DE4A72280B603196E06CC14A', // RN_Weapon_SpeedDebuff_002
        '0CEDEBEF8F4AC6F77D87CDBED1FAF14E', // RN_Weapon_SpeedDebuff_003
        'E8DB6DB08847789D4FD24D9072E8FC1C', // RN_Weapon_SpeedDebuff_004
        'DDE756B9CC4BFC7FBF983EA033BBEA98', // RN_Weapon_SpeedDebuff_005
        '4D9B7F8BE54D1BE089CD008FC31DC74E', // RN_Weapon_SpeedDebuff_006
        'AEBFD51488430C044C721390F51FD948', // RN_Weapon_SpeedDebuff_007
        '2B81D4EED047D6FE2856CDA4C501EF41', // RN_Weapon_SpeedDebuff_008
        '2B91F4348247DBF10122A680011B8A4B', // RN_Weapon_SpeedDebuff_009
        'FB451C6548B09083C206BDA0287EDAE0', // RN_Weapon_SpeedDebuff_T3
        '96F8B03B1D40D60E0D16EB91ECE481A5', // RN_Weapon_StaminaBuff_Lv01
        '9449E42FC44BB727691ECB89FE626577', // RN_Weapon_StaminaBuff_Lv02
        '3D78BDC05141E276B9A1D999A23DD1EF', // RN_Weapon_StaminaBuff_Lv03
        '5A175D7A2A47005646AFDE801042F4D0', // RN_Weapon_StaminaBuff_Lv04
        'DAF621667A47E675C0D63B8914D2A6E8', // RN_Weapon_StaminaBuff_Lv05
        '9312926B8648871AE42FAEBA39C62493', // RN_Weapon_StaminaBuff_Lv06
        'E84813D95D47590A655405B9B22DB1C5', // RN_Weapon_StaminaBuff_Lv07
        '1888DBC334472E2BA3A7B599907E039A', // RN_Weapon_StaminaBuff_Lv08
        '0788687B3B41757056A703ADF11429F7', // RN_Weapon_StaminaBuff_Lv09
        '318284880C6BC565DBE56D8944D9290D', // RN_Weapon_StaminaBuff_001
    ];
}
