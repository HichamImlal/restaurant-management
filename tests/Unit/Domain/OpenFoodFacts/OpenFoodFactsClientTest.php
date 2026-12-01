<?php

namespace App\Tests\Unit\Domain\OpenFoodFacts;

use App\Domain\OpenFoodFacts\OpenFoodFactsClient;
use App\Domain\OpenFoodFacts\OpenFoodFactsUnavailable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OpenFoodFactsClientTest extends TestCase
{
    public function testParsesProductAndAllergenTags(): void
    {
        $client = $this->client(new MockResponse(json_encode([
            'status' => 1,
            'product' => [
                'code' => '12345678',
                'product_name' => 'Oat drink',
                'brands' => 'Example brand',
                'allergens' => 'Oats',
                'allergens_tags' => ['en:oats', 'invalid tag', 'en:oats'],
            ],
        ], JSON_THROW_ON_ERROR), ['http_code' => 200]));

        $product = $client->findProduct('12345678');

        self::assertNotNull($product);
        self::assertSame('Oat drink', $product->name);
        self::assertSame('Example brand', $product->brands);
        self::assertSame(['en:oats'], $product->allergenCodes);
        self::assertTrue($product->hasAllergenData);
    }

    public function testProductWithoutAllergenInformationStaysUnknown(): void
    {
        $client = $this->client(new MockResponse(json_encode([
            'status' => 1,
            'product' => ['code' => '12345678', 'product_name' => 'Plain rice'],
        ], JSON_THROW_ON_ERROR), ['http_code' => 200]));

        $product = $client->findProduct('12345678');

        self::assertNotNull($product);
        self::assertFalse($product->hasAllergenData);
        self::assertSame([], $product->allergenCodes);
    }

    public function testMissingProductReturnsNull(): void
    {
        $client = $this->client(new MockResponse(json_encode(['status' => 0], JSON_THROW_ON_ERROR), ['http_code' => 200]));

        self::assertNull($client->findProduct('12345678'));
    }

    public function testInvalidBarcodeIsRejectedBeforeRequest(): void
    {
        $http = new MockHttpClient(static function (): never {
            throw new \LogicException('HTTP request should not be sent.');
        });
        $client = new OpenFoodFactsClient($http, 'https://world.openfoodfacts.net', 'TestApp/1.0 (test@example.test)', 'off', 'off');

        $this->expectException(\InvalidArgumentException::class);
        $client->findProduct('123-456');
    }

    public function testRateLimitResponseIsReportedAsUnavailable(): void
    {
        $client = $this->client(new MockResponse('', ['http_code' => 429]));

        $this->expectException(OpenFoodFactsUnavailable::class);
        $client->findProduct('12345678');
    }

    public function testUnofficialBaseHostIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new OpenFoodFactsClient(new MockHttpClient(), 'https://example.com', 'TestApp/1.0 (test@example.test)');
    }

    private function client(MockResponse $response): OpenFoodFactsClient
    {
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use ($response): MockResponse {
            self::assertSame('GET', $method);
            self::assertSame('https://world.openfoodfacts.net/api/v3.6/product/12345678.json?fields=code%2Cproduct_name%2Cbrands%2Callergens%2Callergens_tags', $url);
            self::assertSame('User-Agent: TestApp/1.0 (test@example.test)', $options['normalized_headers']['user-agent'][0] ?? null);
            self::assertSame('Authorization: Basic b2ZmOm9mZg==', $options['normalized_headers']['authorization'][0] ?? null);
            return $response;
        });

        return new OpenFoodFactsClient($http, 'https://world.openfoodfacts.net', 'TestApp/1.0 (test@example.test)', 'off', 'off');
    }
}
