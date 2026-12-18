<?php

declare(strict_types=1);

namespace App\Tests\Unit\Controller;

use App\Controller\BilletteriesController;
use App\Service\DataFilterAndPaginator;
use App\Service\HelloAssoApiService;
use DateTimeImmutable;
use DateTimeInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

final class BilletteriesControllerTest extends TestCase
{
    /** @dataProvider responsesWithoutEvents */
    public function testIndexRendersAnEmptyList(mixed $apiResponse): void
    {
        $this->assertIndexRenders($apiResponse, 1, [], 0, 0.0);
    }

    /** @return iterable<string, array{mixed}> */
    public static function responsesWithoutEvents(): iterable
    {
        yield 'API unavailable' => [false];
        yield 'empty response' => [[]];
        yield 'null response' => [null];
        yield 'unexpected response type' => ['invalid'];
        yield 'missing data key' => [['pagination' => ['totalCount' => 0]]];
        yield 'non-array data' => [['data' => 'invalid']];
        yield 'null data' => [['data' => null]];
        yield 'empty event list' => [['data' => []]];
    }

    public function testIndexRendersValidEventsInEndDateOrder(): void
    {
        $now = new DateTimeImmutable();
        $firstEvent = [
            'slug' => 'first-event',
            'state' => 'Public',
            'endDate' => $now->modify('+1 day')->format(DateTimeInterface::ISO8601),
        ];
        $secondEvent = [
            'slug' => 'second-event',
            'state' => 'Public',
            'endDate' => $now->modify('+2 days')->format(DateTimeInterface::ISO8601),
        ];

        $this->assertIndexRenders(
            ['data' => [$secondEvent, $firstEvent]],
            1,
            [$firstEvent, $secondEvent],
            2,
            1.0,
        );
    }

    public function testIndexPreservesTheRequestedPageWhenThereAreNoEvents(): void
    {
        $this->assertIndexRenders(['data' => []], 2, [], 0, 0.0);
    }

    /** @param list<array<string, string>> $events */
    private function assertIndexRenders(
        mixed $apiResponse,
        int $page,
        array $events,
        int $total,
        float $pages,
    ): void {
        $api = $this->createMock(HelloAssoApiService::class);
        $api->expects(self::once())
            ->method('makeApiCall')
            ->with('/v5/organizations/test-asso/forms?formTypes=Event&pageIndex=1&pageSize=100')
            ->willReturn($apiResponse);

        $controller = $this->getMockBuilder(BilletteriesController::class)
            ->setConstructorArgs([$api, new DataFilterAndPaginator(), 'test-asso', 'test-maps-key'])
            ->onlyMethods(['render'])
            ->getMock();
        $response = new Response();
        $controller->expects(self::once())
            ->method('render')
            ->with('billetteries/index.html.twig', [
                'data_forms' => $events,
                'controller_name' => 'Billetteries Gnut 06',
                'total' => $total,
                'pages' => $pages,
                'page' => $page,
            ])
            ->willReturn($response);

        self::assertSame($response, $controller->index($page));
    }
}
