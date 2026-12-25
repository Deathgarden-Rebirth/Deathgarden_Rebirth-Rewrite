<?php

namespace App\Http\Responses\Api\Matchmaking;

use App\Models\Game\Matchmaking\MatchConfiguration;

class MatchProperties implements \JsonSerializable
{
    public MatchConfiguration $matchConfiguration;

    protected string $platform = 'Windows';

    /**
     * @param ?string $assetPath the match configuration asset of the voted map, when the players voted on the map
     */
    public function __construct(MatchConfiguration $matchConfiguration, protected ?string $assetPath = null)
    {
        $this->matchConfiguration = $matchConfiguration;
    }

    public function jsonSerialize(): mixed
    {
        $assetPath = $this->assetPath ?? $this->matchConfiguration->asset_path;

        return [
            'matchConfiguration' => $assetPath,
            'countA' => $this->matchConfiguration->hunters,
            'countB' => $this->matchConfiguration->runners,
            'gameMode' => md5($assetPath) . '-Default',
            'platform' => $this->platform,
        ];
    }
}