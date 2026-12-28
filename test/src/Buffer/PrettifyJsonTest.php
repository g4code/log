<?php

namespace Buffer;

use G4\Log\Buffer\PrettifyJson;
use G4\ValueObject\StringLiteral;

class PrettifyJsonTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @dataProvider prettifyDataProvider
     */
    public function testPrettify($value, $expected): void
    {
        $prettifyJson = new PrettifyJson(new StringLiteral('nd_requests'), ['nd_requests' => ['params']]);

        self::assertSame(
            ['params' => $expected, 'method' => '{"a":1}'],
            $prettifyJson->prettify(['params' => $value, 'method' => '{"a":1}'])
        );
    }

    public function prettifyDataProvider(): array
    {
        return [
            'json string'       => ['{"a":1}', "{\n    \"a\": 1\n}"],
            'invalid json'      => ['not json', 'not json'],
            'integer'           => [5, '5'],
            'array'             => [['a' => 1], ['a' => 1]],
            'empty array'       => [[], []],
        ];
    }
}
