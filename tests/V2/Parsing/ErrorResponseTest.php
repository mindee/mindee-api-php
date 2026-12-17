<?php

declare(strict_types=1);

namespace V2\Parsing;

use Mindee\V2\Parsing\Error\ErrorItem;
use Mindee\V2\Parsing\Error\ErrorResponse;
use Mindee\V2\Parsing\Job\JobResponse;
use PHPUnit\Framework\TestCase;
use TestingUtilities;

class ErrorResponseTest extends TestCase
{
    public function testShouldLoadWith422Error(): void
    {
        $jsonResponse = json_decode(
            file_get_contents(TestingUtilities::getV2DataDir() . '/job/fail_422.json'),
            true
        );
        $response = new JobResponse($jsonResponse);
        self::assertNotNull($response->job);
        self::assertInstanceOf(ErrorResponse::class, $response->job->error);
        self::assertSame(422, $response->job->error->status);
        self::assertStringStartsWith("422-", $response->job->error->code);
        self::assertCount(1, $response->job->error->errors);
        self::assertInstanceOf(ErrorItem::class, $response->job->error->errors[0]);
    }
}
