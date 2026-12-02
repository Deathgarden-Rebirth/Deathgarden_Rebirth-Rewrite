# OG Deathgarden ↔ Rebirth backend: compatibility report (Phase 1)

Status: **investigation only; no backend code was changed.**
Date: 2026-12-02. Backend: `Deathgarden_Rebirth-Rewrite`, branch `dev` @ `de2af82`.

## How this was checked

| Source | What it gave |
|---|---|
| Backend repo (`dist/routes/*.php`, `app/Http/{Controllers,Requests,Responses}`, `app/Enums/Game`) | Every route and the request/response shape the backend expects (= what the BH client sends today). |
| OG `TheExit_BE.exe` in Ghidra (project `OG_DG/TheExit_BE.exe`, image base `0x140000000`) | String table, decompiled request builder for `endOfMatchBis`, UE reflection tables for the catalog structs. |
| Both `TheExit_BE.exe` files, byte-level string diff (ASCII + UTF-16) | Which JSON keys, extension function names, enums and reflected struct fields exist in only one client. **The Ghidra MCP only exposes the OG program, so BH-side evidence is the string diff plus the backend code; no BH addresses are given and the BH Ghidra project was not touched.** Note: the BH exe is your patched build (`Patch-*.ps1`), the OG exe is stock. |
| FModel, OG (UE 4.20) and BH (UE 4.21, with `Deathgarden_Rebirth_1-3-0-Dev_P.pak` mounted) | Both `AssetRegistry.bin` files (parsed), all 553 OG item/data packages exported as JSON, 167 BH item packages (stratified sample, 4 per class/folder group) exported to validate the catalog mapping. |

Evidence notation: `0x142…` = OG string/function address in Ghidra. "String diff" = present/absent in the exe string sets. Anything not proven by a decompiled builder or by two independent signals is marked **unverified**.

Ghidra edits made (OG project only): `FUN_140966c80` → `OGCompat_BuildRequest_Progression_EndOfMatchBis` plus a pre-comment.

---

## 1. Backend endpoint inventory (what BH uses today)

All game routes are under `/api/v1` unless stated; `api.auth` = session cookie required.

| # | Route | Handler | Request (validated) | Response (top level) |
|---|---|---|---|---|
| 1 | `POST auth/provider/steam/login` | SteamAuthController@login | `token` (Steam session ticket) | `{preferredLanguage, friendsFirstSync, fixedMyFriendsUserPlatformId, id, provider{providerId,providerName,userId}, providers[], friends[], triggerResults{success,error}, tokenId, generated, expire, userId, token}` + session cookie |
| 2 | `GET healthcheck` | VersionController | – | `{Health:"Alive"}` |
| 3 | `GET config/VER_LATEST_CLIENT_DATA` | VersionController | – | `{LatestSupportedVersion:"te-18f25613-36778-ue4-374f864b"}` (hard-coded BH build) |
| 4 | `GET config/MATCH_MAKING_REGIONS/raw` | MatchmakingController@getRegions | – | region list |
| 5 | `GET utils/contentVersion/latest/{version}` | VersionController | path `version` must equal stored content version | `{LatestSupportedVersion: <catalogVersion>}` else 404 |
| 6 | `GET services/tex` | VersionController | – | status page object |
| 7 | `GET {catalogVersion}/catalog` (web, no prefix) | CatalogController | – | raw `storage/app/catalog/catalog.json` |
| 8 | `GET/PUT consent/eula2` | EulaConsentController | – | `{IsGiven, ConsentId, UpdateDate, AttentionNeeded, LatestVersion, UserId}` |
| 9 | `GET players/ban/status` | PlayerController | – | `{IsBanned, BanInfo{BanPeriod,BanReason,BanStart,BanEnd,Confirmed,Pending}}` |
| 10 | `GET modifierCenter/modifiers/me` | ModifierCenterController | – | `{TokenId, UserId, RoleIds[]}` |
| 11 | `GET messages/count`, `GET messages/list`, `POST messages/claim`, `DELETE messages/list`, `POST messages/v2/markAs` | InboxController | claim: `received:int, recipientId` | inbox objects |
| 12 | `POST extensions/progression/initOrGetGroups` | MetadataController | `data.skipProgressionGroups`, `data.skipMetadataGroups` (bool, required), `data.playerId?` | `{progressionGroups[{version,objectId,schemaVersion,data{experience{level,experienceToReach,currentExperience},metadata}}], metadataGroups[…]}` with BH group ids `RunnerGroupA–F`, `HunterGroupA–D`, `Runner/HunterProgression`, `PlayerProgression`, `Hunter/Runner/Profile/PlayerMetadata` |
| 13 | `POST extensions/progression/updateMetadataGroup` | MetadataController | `data.reason` (**required**), `data.version`, `data.metadata`, `data.objectId` (enum of BH groups), `data.playerId?` | `{userId, objectId, version, stateName, schemaVarsion, data}` — Hunter/RunnerMetadata **throws "not implemented"** |
| 14 | `POST extensions/challenges/getChallengeProgressionBatch` | ChallengeController | `data.userId`, `data.challengeIds[]` | `{progressionBatch[{challengeId,completed,value,rewardsClaimed}]}` |
| 15 | `POST extensions/challenges/getChallenges` | ChallengeController | `data.userId` (exists), `data.challengeType` (Daily/Weekly/…) | list of `{lifetime{creationTime,expirationTime}, challengeType, challengeId, challengeCompletionValue, faction, challengeBlueprint, rewards}` |
| 16 | `POST extensions/challenges/executeChallengeProgressionOperationBatch` | ChallengeController | `data.userId`, `data.operations[]` | – |
| 17 | `POST extensions/purchase/item` | PurchaseController | `data.objectId`, `data.oldQuantity`, `data.wantedQuantity`, `data.currencyGroup` (**required**) | `{playerId, objectId, quantity, walletEntry[], rewardItems[]}` |
| 18 | `POST extensions/purchase/set` | PurchaseController | `data.itemId`, `data.currencyGroup` (**required**) | `{cost, newBalance, purchasedItems, rewardItems}` |
| 19 | `POST extensions/progression/resetCharacterProgressionForPrestige` | PlayerController | `data.characterId` | prestige result |
| 20 | `POST extensions/progression/playerEndOfMatch` | MatchmakingController | `data.playerId, faction, characterGroup, playtime, platform?, hasQuit, characterState, matchId, matchGameMode, experienceEvents[{type,amount}], earnedCurrencies[], completedChallenges[]` | rewards |
| 21 | `POST extensions/progression/endOfMatch` | MatchmakingController | `data.players[]`, `data.dominantFaction`, `data.matchId` | – |
| 22 | `POST extensions/quitters/getQuitterState` | PlayerController | – | `{strikeRefreshTime, strikeLeft, stayMatchStreak, …}` |
| 23 | `POST extensions/leaderboard/getScores` | LeaderboardController | `data.playerIds[], faction, top, window` | scores |
| 24 | `GET wallet/currencies` | CurrencyController | – | `{list[{balance,currency:"CurrencyA/B/C",currencyGroup:"SoftCurrencyGroup"}]}` |
| 25 | `GET inventories` | PlayerController | `limit` | `{code,message,data{playerId, inventory[{quantity,objectId,lastUpdateAt}]}}` |
| 26 | `POST extensions/inventory/unlockSpecialItems` | PlayerController | `data.additionalSteamAppIds[]` | `{unlockedItems[]}` |
| 27 | `POST queue` | MatchmakingController | `category, side(A/B), additionalUserIds[], checkOnly, region?` | `{status, queueData{position,eta,stable}, matchData{…}}` |
| 28 | `GET match/{id}`, `POST match/{id}/register` (`customData.SessionSettings`), `PUT match/{id}/Close|Kill|Quit`, `DELETE match/{m}/user/{u}` | MatchmakingController | – | `MatchData{matchId, category:"Steam-te-18f25613-36778-ue4-374f864b", rank, creationDateTime, status, creator, players, sideA, sideB, customData{SessionSettings}, props{matchConfiguration,countA,countB,gameMode,platform}, schema:3}` |
| 29 | `POST feedback` | ModerationController | `type, entityId, platformId, reason, details, gameSpecificData{matchId, playerInfoList[]}` | – |
| 30 | `POST gameDataAnalytics[/batch]`, `POST me/richPresence` | inline 200 | – | – |
| 31 | `GET /gamenews/messages` (no prefix) | NewsController | `messageType` + optional filters | news list |
| 32 | `POST /metrics/{httplog,server,client}/event` (204), `POST /metrics/matchmaking/event` (= queue cancel) | inline / MatchmakingController@cancelQueue | `playerId, matchId, playerRole, faction, endState?, group?, region?, groupSize, beginTime, endTime, eventType` | – |
| 33 | `POST /moderation/check/username`, `/moderation/check/chat` | ModerationController | `userId, username` / `userId, language, message` | – |
| 34 | `GET|POST /file/{gameVersion}/{seed}/{mapName}` (web) | MatchmakingController | seed file | – |
| – | `/api/v1/patch/*`, `launcher-*`, `online-players`, admin/web routes | launcher & website, not called by the game | | |

Tests: only `tests/Feature/{ExampleTest,LauncherReleaseTest}.php` and `tests/Unit/ExampleTest.php` (Pest). No game-API tests exist yet.

---

## 2. OG vs BH: endpoint status

Status: **identical** = same path and same keys in both exes; **changed** = same path, different keys/enums; **OG-only**; **BH-only**.

| Endpoint | Status | What has to change for OG | Evidence |
|---|---|---|---|
| `auth/provider/steam/login` | identical (path) | None expected. Response field use by OG **unverified** (`triggerResults` key is BH-only in the string diff; extra keys are harmless). | `0x142aa1070` |
| `healthcheck`, `services/tex` | identical | – | `0x142aa0aa0`, `0x142a6eca0` |
| `config/VER_LATEST_CLIENT_DATA` | changed (value) | Return OG's build string, not the hard-coded BH `te-18f25613-…`. OG string not found as a literal → **unverified**, log what OG compares/sends. | string `VER_LATEST_CLIENT_DATA` both |
| `config/MATCH_MAKING_REGIONS/raw` | identical (path) | – | string present both |
| `utils/contentVersion/latest/{v}` | identical (path) | OG will send a different content version → store per client flavour. | `0x142a9f250` |
| `{catalogVersion}/catalog` | **changed** | Serve `catalog_og.json` for OG. OG parses `FGMCatalogItemData` = {Id, DisplayName, Purchasable, Consumable, IsWeapon, InitialQuantity, DefaultCost[{CurrencyId,Price}], EventCostList, MetaData{GameplayTags, BundleItems, RewardBundleItems, BundlePartOf, BundleDiscountPercent, MinPlayerLevel, Origin}, Faction, CustomizationGameplayTagByFaction, Gender}. BH-only metadata (quality, groupType, following/prerequisite, required challenges, prestige, autoUnlock…) is ignored by OG. | reflection names `0x142900f60–0x1429014f8`, property table `0x1437f67a8`; `/%s/catalog` `0x142ab8858` |
| `consent/eula2` | identical | – | `eula2`, `/consent` `0x142a9f660` |
| `players/ban/status` | identical | – | `0x142a9f190` |
| `modifierCenter/modifiers/me` | **BH-only** | Nothing; OG only has the generic `/modifierCenter` SDK string. | `/modifierCenter/modifiers/` BH-only in diff; OG `0x142aa27b8` |
| `messages/*` (count, list, claim, markAs, v2/markAs) | identical | – | `0x142aa1838`, `0x142aa21f8`, `0x142aa2780` |
| `progression/initOrGetGroups` | **changed** | OG sends only `skipProgressionGroups`, `skipMetadataGroups` (no `playerId`/`playerName`). Response must use **OG group ids**: `PlayerProgression, HunterProgression, RunnerProgression, PlayerMetadata, HunterMetadata, RunnerMetadata, TheHartHunterGroup, InquisitorHunterGroup, ThePoacherHunterGroup, SawbonesRunnerGroup, BiometricRunnerGroup, InsightRunnerGroup, HoarderRunnerGroup, GhostRunnerGroup` (BH: `RunnerGroupA–F`, `HunterGroupA–D`). Metadata payloads differ (see §3). | `0x142aa1ee8`; enum `EGMGroupTypeEnum::*` `0x142a52ce0–0x142a52f50` |
| `progression/updateMetadataGroup` | **changed** | OG sends `objectId, version, metadata` only — **no `reason`, no `playerId`**. Backend validation (`data.reason` required) will reject every OG call → make `reason` optional for OG. Must implement `HunterMetadata`/`RunnerMetadata` (OG's loadout lives there; backend currently throws). | `0x142aa2148`; keys preceding the name in both exes |
| `progression/getMetadataGroup` | **OG-only** (in use by BH backend: no route) | Add route: keys `tokenId, objectId`. Response shape **unverified**. | `0x142aa1d00` |
| `progression/endOfMatch` | changed / unused by OG? | OG binary keeps an `endOfMatch` with `players, winnerFaction, matchId`, but Ghidra shows **no xref** to that string. | `0x142aa1a10` (no xrefs) |
| `progression/endOfMatchBis` | **OG-only** | Add route; body `{players[], dominantFaction, matchId}` (same keys as BH `endOfMatch`). Element type of `players[]` **unverified** (looks like strings). | builder `0x140966c80` (renamed), string `0x142aa1bb0` |
| `progression/playerEndOfMatch` | **BH-only** | OG has no per-player end-of-match call. Post-match XP/currency must come from another call → **unverified**; candidates: generic SDK `POST /progression/experience {groupExperiences}` (`0x142aa1b18`) and `/metrics/endofmatch/event` (`0x1428c9048`). Needs live capture. | diff: `playerEndOfMatch`, `experienceEvents`, `earnedCurrencies`, `matchGameMode`, `characterGroup` BH-only |
| `progression/resetCharacterProgressionForPrestige` | **BH-only** | Not needed (OG has no prestige). | diff |
| `challenges/getChallenges` | identical (keys `userId, challengeType`) | OG `EGMChallengeType` = Daily/Weekly/Event. Response field use **unverified**. | `0x142a9fe10` |
| `challenges/getChallengeProgressionBatch` | identical (`userId, challengeIds`) | – | `0x142a9fc48` |
| `challenges/executeChallengeProgressionOperationBatch` | **BH-only** | – | diff |
| `challenges/getChallengeProgression` | **OG-only** | Add: `userId, challengeId`. | `0x142a9f9f0` |
| `challenges/saveChallengeProgression` | **OG-only** | Add: `userId, challengeId, progression`. | `0x142aa0180` |
| `challenges/completeChallengeProgression` | **OG-only** | Add: `userId, challengeId`. | `0x142a9f890` |
| `challenges/resetChallengeProgression` | **OG-only** | Add: `userId, challengeId`. | `0x142aa0060` |
| `challenges/claimChallengeRewards` | **OG-only** | Add: `userId, challengeId, challengeType`. | `0x142a9f5f0` |
| `purchase/item` | **changed** | OG sends `objectId, oldQuantity, wantedQuantity, currencyType` — **no `currencyGroup`** (required today). | keys preceding `purchase` in both exes |
| `purchase/set` | **changed** | OG sends `itemId, currencyId`; BH sends `itemId, currencyGroup`. | same |
| `quitters/getQuitterState` | **BH-only** | – | diff |
| `leaderboard/getScores` | **BH-only** | – | diff |
| `wallet/currencies` | changed | OG has **no `EGMCurrency` enum**; currency ids are strings and the cosmetic currency is `PROGRESSION_CURRENCY` (see §4c). Return that instead of CurrencyA/B/C. Response format **unverified** → log. | diff |
| `inventories` | identical (path) | `lastUpdateAt` key is BH-only in the diff → OG probably ignores it (harmless). | `0x142aa2b58` |
| `inventory/unlockSpecialItems` | identical (`additionalSteamAppIds`) | App-id → item mapping must use OG item ids. | `0x142aa0c80` |
| `queue`, `match/*`, `/metrics/matchmaking/event` | identical (paths, keys `category, side, additionalUserIds, checkOnly, region`) | `category` / match `category` strings embed the BH build (`Steam-te-18f25613-…`) → must be OG's. `MatchProperties.gameMode/matchConfiguration` asset paths must exist in OG. OG also has `/queue/cancel`, `/queue/info` (BH too). | `0x142aa0fe8`, `0x142a9e258`, `0x1428c9068` |
| `feedback`, `moderation/check/*` | identical | `PlayerReportReason` enum values **unverified**. | `0x142a9e730`, `0x142a6ebc0` |
| `gamenews/messages` | identical | – | `0x142a6eac8` |
| `gameDataAnalytics[/batch]` | identical | OG additionally knows `/gameDataAnalytics/eventTypes` (OG-only string) → stub 200. | `0x142aa0bc8` |
| `me/richPresence` | **BH-only** | – | diff |
| `/utils/extensions/…` | OG-only string | Generic SDK path; no game call found → **unverified**, catch-all log. | diff |

### Auth / login flow
Same Steam-ticket login path in both exes. No OG-only auth provider (OG lacks BH's dmm/nintendo providers). Differences in what OG reads from the login response are **unverified**.

---

## 3. Characters, groups and metadata (biggest functional change)

| | BH (backend today) | OG (from exe) |
|---|---|---|
| Hunters | Stalker, Inquisitor, Poacher, Mass (Veteran) → `HunterGroupA–D` | `EGMCharacter::TheHartHunter, InquisitorHunter, ThePoacherHunter`, plus `DefaultHunter` → groups `TheHartHunterGroup, InquisitorHunterGroup, ThePoacherHunterGroup` |
| Runners | Smoke/Fog, Ink, Ghost, Sawbones, Switch, Dash → `RunnerGroupA–F` | `SawbonesRunner, BiometricRunner, InsightRunner, HoarderRunner, GhostRunner`, plus `DefaultRunner` → `Sawbones/Biometric/Insight/Hoarder/GhostRunnerGroup` |
| Character tags | `Runner.Smoke`, `Hunter.Stalker`, … | none of these tags in OG; characters are enum values |
| `PlayerMetadataGroupData` | LastPlayedFaction, LastPlayedRunnerId, LastPlayedHunterId, ShouldPlayWithoutContextualHelp, HasPlayedDeathGarden1 | **LastPlayedFaction, ShouldPlayWithoutContextualHelp** only |
| `FactionMetadataGroupData` | Name, Gender, CharacterId, Equipment, Perks, Primary/Secondary/PowerWeaponId, ConsumableId, HasPlayedTutorial (unused by backend) | Name, Gender, **CharacterType**, Equipment, Perks, PrimaryWeaponId, SecondaryWeaponId, PowerWeaponId, HasPlayedTutorial — **this is OG's loadout** |
| `CharacterMetadataGroupData` | CharacterId, PrestigeLevel, Equipment, EquippedPerks/Powers/Weapons/Bonuses/Consumables, PickedChallenges | no reflected fields found next to the struct name → **unverified** (possibly empty in OG) |

Evidence: reflection name runs found immediately before each struct name in both exes (`PlayerMetadataGroupData`, `FactionMetadataGroupData`, `CharacterMetadataGroupData`).

Consequences: `ItemGroupType`, `MetadataGroup`, `Characters/Hunter/Runner` enums, `CharacterItemConfig` classes, `character_data` rows and the "picked challenges per item" system are BH-specific. OG needs its own enums/configs and faction-level loadout storage.

---

## 4. Catalog

### 4a. How BH `catalog.json` maps to assets (validated)

Your `D:\Rebirth\New\Catalog\catalog.json`: 1 549 entries (the repo copy has 1 410; the 139 extra ids are newer Rebirth items). 1 535 of them resolve to a `Guid` under `TheExit/Content/Items` in the BH registry; 14 don't (T-800 Fog/Sawbones parts, `HT_Character_TheBreaker`, `HT_SMG_010`, `RN_Bonus_MedRelay`, `RN_Perk_HeadshotVampire` — not in the mounted paks).

Field agreement measured on the 167-asset BH sample:

| Catalog field | Source in asset | Match |
|---|---|---|
| `id` | `Guid` without dashes, upper-case | 100 % |
| `displayName` | `<AssetName>_<DisplayName.SourceString>` with spaces → `_` and `'` → `\'` | 154/167 (rest renamed server-side) |
| `metaData.gameplayTags` | `TagContainer` (order may differ) | 166/167 |
| `metaData.followingItem` | `FollowingItem` → target Guid | 167/167 |
| `metaData.prerequisiteItem` | reverse of `FollowingItem` (checked 855/855 in catalog) | derived |
| `metaData.requiredChallengesToComplete` | `RequiredChallengesToComplete[].ChallengeId` | 167/167 |
| `metaData.quality` | `Quality` (default Basic) | 147/167 |
| `metaData.origin`, `groupType` | `Origin`, `GroupType` | 167/167 |
| `initialQuantity` | `InitialQuantity` | 162/167 |
| `metaData.minCharacterLevel` | `MinCharacterLevel` | 165/167 |
| `metaData.autoUnlockItemIds` | `AutoUnlockItemIds` (order may differ) | 166/167 |
| `consumable` | `Consumable` | 167/167 |
| `defaultCost` | asset `DefaultCost` is **not** the source; only 67/167 match → prices are server-tuned (`CatalogPriceConfig` / `GenerateCatalogPrices`) | 40 % |
| `metaData.bundleItems` etc. | `BundleItems` / server data | partial |
| `unique`, `nonSecure`, `eventCostList`, `consumptionReward` | constant (`false`/`[]`) in all 1 549 entries | – |

### 4b. OG item assets (every package under `TheExit/Content/Items`)

799 packages; all 553 non-Blueprint data packages were exported and read. 515 carry an item `Guid` → **515 entries in `catalog_og.json`**. The other 284 are classified from the asset registry (class shown).

| Folder | Packages | Catalog items | Classes |
|---|---:|---:|---|
| `(root)` | 6 | 0 | DataTable 5, CustomizationTaggingData 1 |
| `Abilities/{Common,Hunter,Runner}` | 21 | 0 | Blueprint 21 |
| `Common/Character` (logos) | 40 | 40 | LoadoutCustomizationSetItem 40 |
| `Customization` | 1 | 0 | CustomizationScalabilitySettings 1 |
| `GameplayEffects/{Common,Hunter,Runner}` | 50 | 0 | Blueprint 50 |
| `Hunters` (loc table) | 1 | 0 | StringTable 1 |
| `Hunters/Character/Defaults` | 5 | 5 | CustomizationSetItem 5 |
| `Hunters/Character/Items_InProgress` | 40 | 40 | LoadoutCustomizationSetItem 37, BP_RangedWeapon_Item_C 3 |
| `Hunters/Character/Items_Released` | 97 | 97 | LoadoutCustomizationSetItem 85, BP_RangedWeapon_Item_C 12 |
| `Hunters/Character/SlotSets` | 7 | 0 | ItemSlotSet 7 |
| `Hunters/Consumables` | 1 | 1 | BP_Consumable_Item_C 1 |
| `Hunters/Perks` | 31 | 31 | LoadoutItemAsset 31 |
| `Hunters/Powers` | 8 | 8 | BP_Ability_Item_C 8 |
| `Hunters/Weapons` | 52 | 51 | CustomizationSetItem 22, LoadoutCustomizationSetItem 10, LoadoutItemAsset 9, BP_RangedWeapon_Item_C 9, BP_MeleeWeapon_Item_C 1, ItemSlotSet 1 |
| `ItemTemplates/*` | 237 | 57 | Blueprint 175 (templates/data), LoadoutItemAsset 57 (runner bow/caltrop mods), ItemSlotSet 2, PhysicalMaterial 2, PhysicsAsset 1 |
| `Runners/Character/Defaults` | 10 | 10 | CustomizationSetItem 10 |
| `Runners/Character/Items_Inprogress` | 36 | 36 | LoadoutCustomizationSetItem 36 |
| `Runners/Character/Items_Released` | 107 | 107 | LoadoutCustomizationSetItem 107 |
| `Runners/Character/MetaData` | 7 | 0 | ItemMetadataAsset 7 |
| `Runners/Character/SlotSets` | 10 | 0 | ItemSlotSet 10 |
| `Runners/Consumables` | 1 | 1 | BP_Consumable_Item_C 1 |
| `Runners/Perks` | 28 | 28 | LoadoutItemAsset 28 |
| `Runners/Weapons` | 3 | 3 | BP_Ability_Item_C 1, CustomizationSetItem 1, BP_RangedWeapon_Item_C 1 |
| **Total** | **799** | **515** | |

Only 73 OG ids also exist in the BH catalog (mostly legacy `DEFT`/`PROG` cosmetics); their BH values were **not** copied.

### 4c. Catalog fields: OG vs BH, 1:1 check

OG's catalog JSON is parsed into `FGMCatalogData { Result: TArray<FGMCatalogItemData> }`. Field lists come from the UE reflection tables in the OG exe (names at `0x142900f60–0x1429014f8`, property-param tables at `0x1437f67a8` and `0x1437f6f40`; the type byte of each entry gives the UE property class). JSON keys are the camelCase form of these names, same as the BH catalog.

**Item level** — the reflected `FGMCatalogItemData` field list is identical in both exes:

| Key | OG type | In BH `catalog.json`? | Note |
|---|---|---|---|
| `id` | FString | yes | |
| `displayName` | FString | yes | |
| `purchasable` | bool | yes | |
| `consumable` | bool | yes | |
| `isWeapon` | bool | **no** | exists in both clients, never sent by the BH catalog |
| `initialQuantity` | int | yes | |
| `defaultCost[]` | `{currencyId: FString, price: int}` | yes | OG `currencyId` is a **string**; BH has the `EGMCurrency` enum (CurrencyA/B/C…) which doesn't exist in OG |
| `eventCostList[]` | `{name, startDate, endDate, cost[]}` | yes (always `[]`) | |
| `metaData` | struct, see below | yes | |
| `faction` | enum `EFactions` (None/Hunter/Runner/Emcee) | **no** | |
| `customizationGameplayTagByFaction` | map `EFactions → FGameplayTagContainer` | **no** | |
| `gender` | enum `EGenders` (None/Male/Female) | **no** | |
| `consumptionReward`, `unique`, `nonSecure` | – | yes | **not in either client struct**; server-only leftovers from the original BHVR catalog (constant in all 1 549 entries) |

**`metaData`** — this is where OG differs. OG's `FGMCatalogItemMetaData` has exactly 7 fields (11 property entries incl. array inner/enum underlying):

| Key | OG type | BH catalog |
|---|---|---|
| `gameplayTags` | `TArray<FGameplayTag>` | yes (strings; FGameplayTag imports from a string, OG behaviour **unverified**) |
| `bundleItems` | `TArray<FString>` | yes (698 entries) |
| `rewardBundleItems` | `TArray<FString>` | yes |
| `bundlePartOf` | FString | yes |
| `bundleDiscountPercent` | int | yes |
| `minPlayerLevel` | int | yes |
| `origin` | enum `EItemOrigin` | yes, but **different values** (below) |
| `requiredChallengesToComplete`, `minCharacterLevel`, `freeForUserCreatedAfter/Before`, `isUnbreakableFullset`, `quality`, `groupType`, `followingItem`, `prerequisiteItem`, `autoUnlockItemIds`, `itemAssignments`, `prestigeLevelRewards` | **do not exist in OG** | BH only (`FollowingItem`, `PrerequisiteItem`, `RequiredChallengesToComplete`, `MinCharacterLevel`, `FreeForUserCreated*`, `IsUnbreakableFullset`, `AutoUnlockItemIds`, `PrestigeLevelRewards` are absent from the OG exe; OG has **no item-quality enum at all**) |

Enum differences:

| Enum | OG | BH |
|---|---|---|
| `EItemOrigin` | None, Deluxe, Dev, BeforeEarly, EarlyAccess, DeadByDaylight, HeartsAndMinds, Event, DlcT800, TestServerHelper | None, Alienware, Deluxe, Dev, DeadByDaylight, DeathGarden1, HeartAndMinds, Event, DlcT800 (backend enum spells it `HeartAndMinds`) |
| Currency | no enum; `CurrencyId` is a free string. Only literal found: `PROGRESSION_CURRENCY` (47 wide-string uses). The store item UI struct has `ProgressionCurrencyPrice` / `HasEnoughProgressionCurrency` → cosmetics are bought with the progression currency. | `EGMCurrency` CurrencyA/B/C/HARD/PROGRESSION + `EGMCurrencyGroup` Soft/Hard |
| `EItemTier` (weapon mods) | None, Tier1–4 | – |

**What `catalog_og.json` now contains** (rebuilt in OG's field set, same compact single-line style, 515 items):

| Key | Value | Source |
|---|---|---|
| `id` | `Guid` | asset, 515/515 |
| `displayName` | `<AssetName>_<DisplayName>` (BH rule) | asset, 464; 51 without display name → asset name |
| `gameplayTags` | `TagContainer` | asset, 485; 30 → `[]` |
| `faction` | from `TagQuery`: only `Class.Hunter` → Hunter, only `Class.Runner` → Runner, both/none → `None` | asset (135 Hunter, 199 Runner, 181 None) — mapping of "both" to `None` is **unverified** |
| `isWeapon` | `true` for `BP_RangedWeapon_Item_C` / `BP_MeleeWeapon_Item_C` (26) | asset class; meaning of the flag **unverified** |
| `purchasable`, `initialQuantity`, `defaultCost` | see §4d (price 1 / default unlocks) | decision |
| `consumable`, `eventCostList`, bundle fields, `minPlayerLevel`, `origin`, `gender`, `customizationGameplayTagByFaction` | `false` / `0` / `[]` / `""` / `"None"` / `{}` | **no data in OG item assets** |

OG-only asset data without a catalog key (child items of fullsets/outfits, weapon-mod tier, version, point value, asset path, class) stays in `catalog_og_unmapped_fields.json`.

### 4d. Catalog decisions (2026-12-02)

1. **Prices**: every non-default item costs `1 × PROGRESSION_CURRENCY` (`purchasable: true`).
2. **Starting inventory**: 86 default items get `initialQuantity: 1`, `purchasable: false`, no cost. Rule: asset in a `Defaults` folder, or name contains `_DEFT_` or `Default`, and not in `Items_InProgress`.
3. **Still open**: origin, bundles, min player level, gender, tag-by-faction (not in assets); fullset `ChildItems` → `bundleItems` not mapped; 51 items without display name; base weapons/perks/powers that are not named "Default" are not unlocked (need a rule or the faction-level unlock data).
4. The backend's `ImportCatalog` command reads BH-only keys → the OG deployment needs its own import path.

---

## 5. Architecture

Target deployment: OG backend on the same server, **own container and own database**, host `og.playdeathgarden.live`.

That settles detection: no header/host sniffing inside one process. Each container is started with a config flag (`GAME_CLIENT=og|bh`), so the choice is per deployment.

**Recommendation: one codebase, a deployment-level flag** (option (a) with the config-flag variant):
- `config/game.php` → `client` from env; a small service provider binds the flavour-specific pieces: route file (`deathgardenApi.php` vs `deathgardenApiOg.php`), enums/configs for characters and groups, catalog/progression file paths (`storage/app/catalog/og/catalog_og.json`), Form Requests where keys differ.
- Separate DB means OG can use its own migrations for OG-only tables (faction loadouts, OG character progression) without touching BH tables; shared tables (users, bans, inbox, news, moderation, matchmaking) get the same migrations in both DBs.
- BH container keeps running exactly as today with `GAME_CLIENT=bh` (default), so BH behaviour can't change unless shared code changes.
- Pros: one repo, fixes to shared parts (auth, moderation, inbox, matchmaking) reach both; no cross-client data mixing; simple ops (same image, different env + DB).
- Cons: some `if og` branching / binding in providers; tests needed so shared code changes don't break the other client.

**Option (b), OG-only branch**, gives a faster first login but becomes a permanent fork that has to be synced by hand. With separate containers already planned, (a) costs little extra.

### Phase 2 order (one commit per system)
1. `GAME_CLIENT` flag + provider wiring, OG route file, debug logging of every OG request (body, headers, UA) + catch-all logging route.
2. Version / content version / catalog for OG (`catalog_og.json`, OG catalog import).
3. OG enums + `initOrGetGroups` / `updateMetadataGroup` (faction loadouts, `reason` optional) / `getMetadataGroup`.
4. Wallet (`PROGRESSION_CURRENCY`, faction levels) + inventory + purchase (`currencyType`/`currencyId`), after the pricing decision.
5. Challenges (5 OG calls).
6. Matchmaking strings (category/build), `endOfMatchBis`, post-match rewards (after live capture).

## 6. Unverified items (to confirm on a live OG test)
- What OG sends as client/content version and in the User-Agent.
- Which call delivers post-match XP/currency for OG (`/progression/experience`? metrics?).
- Element type of `players[]` in `endOfMatchBis`.
- OG response expectations for `getMetadataGroup`, challenges, `PlayerReportReason` values.
- Exact `wallet/currencies` response OG expects (currency id `PROGRESSION_CURRENCY` is confirmed as a literal; group/format and whether faction level is read from progression groups or wallet are not).
- Whether OG reads any field of the login response beyond what BH reads.
- Whether `CharacterMetadataGroupData` is really empty in OG.
- Whether `/utils/extensions/` and `/gameDataAnalytics/eventTypes` are called at all.

## 7. Phase 2 status (branch `feature/og-deathgarden`)

| System | Status |
|---|---|
| `GAME_CLIENT` flag, OG route file, request logging, logging fallback | done |
| OG catalog serving + `app:import-og-catalog`, OG build string (`OG_LATEST_CLIENT_VERSION`) | done; build string must be filled from the first OG log |
| OG progression/metadata groups (`initOrGetGroups`, `updateMetadataGroup` without `reason`, `getMetadataGroup`) | done; response shapes unverified |
| Wallet (`PROGRESSION_CURRENCY`), purchases (`currencyType` / `currencyId`), OG default inventory | done; response shapes unverified |
| OG challenge calls (get/save/complete/reset/claim, batch) | done; reward granting open (no OG reward data) |
| `endOfMatchBis` | done (routed to the existing handler) |
| Per-player post-match rewards / XP / currency gain | **open**, OG call unknown, logged by the fallback |
| Weapons/perks/powers unlock rule | **open**, waiting for your answer |
