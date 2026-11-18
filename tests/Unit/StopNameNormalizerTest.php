<?php

namespace Tests\Unit;

use App\Services\StopNameNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StopNameNormalizerTest extends TestCase
{
    #[DataProvider('stationNames')]
    public function test_preserves_display_names_and_produces_comparison_keys(string $name, string $display, string $normalized): void
    {
        $normalizer = new StopNameNormalizer;

        $this->assertSame($display, $normalizer->displayName($name));
        $this->assertSame($normalized, $normalizer->normalize($name));
    }

    /** @return array<string, array{string, string, string}> */
    public static function stationNames(): array
    {
        return [
            'repeated city' => ['Rotterdam, Rotterdam Centraal', 'Rotterdam Centraal', 'rotterdam centraal'],
            'plain name' => ['Rotterdam Centraal', 'Rotterdam Centraal', 'rotterdam centraal'],
            'hyphen' => ['Rotterdam-Centraal', 'Rotterdam-Centraal', 'rotterdam centraal'],
            'different city' => ['Amsterdam Centraal', 'Amsterdam Centraal', 'amsterdam centraal'],
            'retain city before other stop' => ['Rotterdam, Blaak', 'Rotterdam, Blaak', 'rotterdam blaak'],
            'word boundary' => ['Berg, Bergen Station', 'Berg, Bergen Station', 'berg bergen station'],
            'retain digits and accents' => ['Évry, Évry Station 2', 'Évry Station 2', 'évry station 2'],
            'retain non Latin alphabet' => ['東京駅', '東京駅', '東京駅'],
            'normalize spaces' => ['  Rotterdam,   Rotterdam Centraal  ', 'Rotterdam Centraal', 'rotterdam centraal'],
            'retain Blijdorpzijde' => ['Rotterdam, Rotterdam Centraal Blijdorpzijde', 'Rotterdam Centraal Blijdorpzijde', 'rotterdam centraal blijdorpzijde'],
        ];
    }

    #[DataProvider('countrySuffixes')]
    public function test_removes_only_a_trailing_suffix_matching_the_known_country(string $name, ?string $country, string $display, string $normalized): void
    {
        $normalizer = new StopNameNormalizer;

        $this->assertSame($display, $normalizer->displayName($name, $country));
        $this->assertSame($normalized, $normalizer->normalize($name, $country));
    }

    /** @return array<string, array{string, ?string, string, string}> */
    public static function countrySuffixes(): array
    {
        return [
            'Dutch suffix' => ['Rotterdam Centraal (NL)', 'NL', 'Rotterdam Centraal', 'rotterdam centraal'],
            'combined with repeated city' => ['Rotterdam, Rotterdam Centraal (NL)', 'NL', 'Rotterdam Centraal', 'rotterdam centraal'],
            'case insensitive' => ['Rotterdam Centraal (nl)', 'nl', 'Rotterdam Centraal', 'rotterdam centraal'],
            'trailing spaces' => ['Rotterdam Centraal (NL)  ', 'NL', 'Rotterdam Centraal', 'rotterdam centraal'],
            'other country' => ['Bruxelles Central (BE)', 'BE', 'Bruxelles Central', 'bruxelles central'],
            'retain unknown country' => ['Rotterdam Centraal (NL)', null, 'Rotterdam Centraal (NL)', 'rotterdam centraal nl'],
            'retain different country' => ['Rotterdam Centraal (NL)', 'BE', 'Rotterdam Centraal (NL)', 'rotterdam centraal nl'],
            'retain Metro' => ['Rotterdam Centraal (Metro)', 'NL', 'Rotterdam Centraal (Metro)', 'rotterdam centraal metro'],
            'retain middle suffix' => ['Rotterdam (NL) Centraal', 'NL', 'Rotterdam (NL) Centraal', 'rotterdam nl centraal'],
        ];
    }
}
