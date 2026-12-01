<?php

namespace App\Domain\OpenFoodFacts;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use UnexpectedValueException;

final class OpenFoodFactsClient
{
    private string $baseUrl;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(OPEN_FOOD_FACTS_BASE_URL)%')]
        string $baseUrl,
        #[Autowire('%env(OPEN_FOOD_FACTS_USER_AGENT)%')]
        private readonly string $userAgent,
        #[Autowire('%env(OPEN_FOOD_FACTS_BASIC_AUTH_USER)%')]
        private readonly string $basicAuthUser = '',
        #[Autowire('%env(OPEN_FOOD_FACTS_BASIC_AUTH_PASSWORD)%')]
        private readonly string $basicAuthPassword = '',
    ) {
        $parsed = parse_url($baseUrl);
        $allowedHosts = ['world.openfoodfacts.org', 'world.openfoodfacts.net'];
        if (!is_array($parsed)
            || ($parsed['scheme'] ?? null) !== 'https'
            || !in_array($parsed['host'] ?? '', $allowedHosts, true)
            || isset($parsed['user'])
            || isset($parsed['pass'])
            || isset($parsed['query'])
            || isset($parsed['fragment'])
            || !in_array($parsed['path'] ?? '', ['', '/'], true)
            || !in_array($parsed['port'] ?? 443, [443], true)
        ) {
            throw new \InvalidArgumentException('Open Food Facts base URL must use an official HTTPS deployment.');
        }
        if (($basicAuthUser === '') !== ($basicAuthPassword === '')) {
            throw new \InvalidArgumentException('Both Open Food Facts staging credentials must be configured together.');
        }
        if (!preg_match('/^[A-Za-z0-9._-]+\/[A-Za-z0-9._-]+ \([^)]+\)$/D', $userAgent)) {
            throw new \InvalidArgumentException('Open Food Facts User-Agent must identify the app and a contact.');
        }
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function findProduct(string $barcode): ?OpenFoodFactsProduct
    {
        $barcode = trim($barcode);
        if (!preg_match('/^[0-9]{8,14}$/D', $barcode)) {
            throw new \InvalidArgumentException('Barcode must contain 8 to 14 digits.');
        }

        $options = [
            'headers' => [
                'Accept' => 'application/json',
                'User-Agent' => $this->userAgent,
            ],
            'query' => ['fields' => 'code,product_name,brands,allergens,allergens_tags'],
            'timeout' => 5,
            'max_redirects' => 0,
            'max_duration' => 8,
        ];
        if ($this->basicAuthUser !== '') {
            $options['auth_basic'] = [$this->basicAuthUser, $this->basicAuthPassword];
        }

        try {
            $response = $this->httpClient->request(
                'GET',
                $this->baseUrl.'/api/v3.6/product/'.$barcode.'.json',
                $options,
            );
            $statusCode = $response->getStatusCode();
            if ($statusCode === 404) {
                return null;
            }
            if ($statusCode === 429 || $statusCode >= 500) {
                throw new OpenFoodFactsUnavailable(sprintf('Open Food Facts returned HTTP %d.', $statusCode));
            }
            if ($statusCode !== 200) {
                throw new OpenFoodFactsUnavailable(sprintf('Open Food Facts returned HTTP %d.', $statusCode));
            }
            $payload = $response->toArray(false);
        } catch (TransportExceptionInterface|DecodingExceptionInterface $exception) {
            throw new OpenFoodFactsUnavailable('Open Food Facts could not be reached.', previous: $exception);
        }

        if (!is_array($payload)) {
            throw new OpenFoodFactsUnavailable('Open Food Facts returned an invalid response.');
        }

        return $this->parseProduct($barcode, $payload);
    }

    /** @param array<string, mixed> $payload */
    private function parseProduct(string $requestedBarcode, array $payload): ?OpenFoodFactsProduct
    {
        if (($payload['status'] ?? null) !== 1 || !is_array($payload['product'] ?? null)) {
            return null;
        }

        $product = $payload['product'];
        $returnedBarcode = $product['code'] ?? $payload['code'] ?? null;
        if (!is_string($returnedBarcode) || $returnedBarcode !== $requestedBarcode) {
            return null;
        }

        $name = $this->optionalText($product['product_name'] ?? null, 250);
        $brands = $this->optionalText($product['brands'] ?? null, 250);
        $allergenLabel = $this->optionalText($product['allergens'] ?? null, 1000);
        $allergenCodes = [];
        if (is_array($product['allergens_tags'] ?? null)) {
            foreach (array_slice($product['allergens_tags'], 0, 100) as $tag) {
                if (is_string($tag) && strlen($tag) <= 80 && preg_match('/^[a-z]{2}:[a-z0-9-]+$/iD', $tag)) {
                    $allergenCodes[] = strtolower($tag);
                }
            }
        }
        $allergenCodes = array_values(array_unique($allergenCodes));

        return new OpenFoodFactsProduct(
            $requestedBarcode,
            $name,
            $brands,
            $allergenCodes,
            $allergenLabel,
            $allergenCodes !== [] || $allergenLabel !== null,
            'https://world.openfoodfacts.org/product/'.$requestedBarcode,
        );
    }

    private function optionalText(mixed $value, int $maxLength): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim(strip_tags($value));
        if ($value === '') {
            return null;
        }
        $characterCount = preg_match_all('/./us', $value, $characters);
        if ($characterCount === false) {
            return null;
        }
        return $characterCount > $maxLength
            ? implode('', array_slice($characters[0], 0, $maxLength))
            : $value;
    }
}
