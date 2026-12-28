<?php

namespace Buffer;

use G4\Log\Adapter\Redis;
use G4\Log\Adapter\RedisElasticsearchCurl;
use G4\Log\Buffer\RedisToElastic;
use G4\ValueObject\IntegerNumber;
use G4\ValueObject\StringLiteral;

class RedisToElasticTest extends \PHPUnit\Framework\TestCase
{
    public function testArrayFieldDoesNotBreakTheBatch(): void
    {
        $sentData = $this->transfer([
            json_encode(['id' => 1, 'params' => ['a' => 1]]),
            json_encode(['id' => 2, 'params' => '{"a":1}']),
            json_encode(['id' => 3, 'params' => str_repeat('z', 200)]),
        ]);

        self::assertSame([1, 2, 3], array_column($sentData, 'id'));
        self::assertSame(['a' => 1], $sentData[0]['params']);
        self::assertSame("{\n    \"a\": 1\n}", $sentData[1]['params']);
        self::assertStringStartsWith(str_repeat('z', 50) . '...[truncated', $sentData[2]['params']);
    }

    /**
     * @dataProvider invalidLogDataProvider
     */
    public function testInvalidLogIsSkippedAndReported(string $invalidLog): void
    {
        $errorLog = tempnam(sys_get_temp_dir(), 'g4-log');
        $previousErrorLog = ini_set('error_log', $errorLog);

        try {
            $sentData = $this->transfer([
                json_encode(['id' => 1]),
                $invalidLog,
                json_encode(['id' => 3]),
            ]);
            $reported = file_get_contents($errorLog);
        } finally {
            ini_set('error_log', (string) $previousErrorLog);
            unlink($errorLog);
        }

        self::assertSame([1, 3], array_column($sentData, 'id'));
        self::assertSame(1, substr_count($reported, 'Skipped invalid nd_requests log'));
    }

    public function invalidLogDataProvider(): array
    {
        return [
            'empty string'   => [''],
            'truncated json' => ['{"id":2,"params":"abc'],
            'json null'      => ['null'],
            'json scalar'    => ['5'],
        ];
    }

    private function transfer(array $logs): array
    {
        $redis = $this->createMock(Redis::class);
        $redis->method('getKey')->willReturn(new StringLiteral('nd_requests'));
        $redis->expects(self::once())->method('fetchAndClear')->willReturn($logs);
        $redis->expects(self::never())->method('doRPushBatch');

        $sentData = [];
        $elastic = $this->createMock(RedisElasticsearchCurl::class);
        $elastic->expects(self::once())->method('sendAll')->willReturnCallback(
            static function (array $data) use (&$sentData) {
                $sentData = $data;
            }
        );

        (new RedisToElastic($redis, $elastic, new IntegerNumber(100)))
            ->setPrettyPrintFields(['nd_requests' => ['params']])
            ->setTruncatedFields(['truncate_above' => 100, 'truncate_to' => 50, 'nd_requests' => ['params']])
            ->transferData()
            ->insertIntoES();

        return $sentData;
    }
}
