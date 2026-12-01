<?php

namespace App\Domain\OpenFoodFacts;

use App\Domain\Allergen\AllergenReviewStatus;
use App\Entity\Ingredient;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class OpenFoodFactsLookupService
{
    private const CACHE_TTL_SECONDS = 86_400;

    public function __construct(
        private readonly OpenFoodFactsClient $client,
        private readonly RateLimiterFactoryInterface $openFoodFactsProductLimiter,
    ) {
    }

    public function lookup(Ingredient $ingredient, bool $forceRefresh = false): ?OpenFoodFactsProduct
    {
        $barcode = $ingredient->getBarcode();
        if ($barcode === null) {
            throw new \DomainException('Set an ingredient barcode before looking up product data.');
        }
        $fetchedAt = $ingredient->getOpenFoodFactsFetchedAt();
        if (!$forceRefresh && $fetchedAt !== null && $fetchedAt->getTimestamp() >= time() - self::CACHE_TTL_SECONDS) {
            return $this->productFromCache($ingredient->getOpenFoodFactsData(), $barcode);
        }

        if (!$this->openFoodFactsProductLimiter->create('application-egress')->consume(1)->isAccepted()) {
            throw new OpenFoodFactsRateLimited('Open Food Facts lookup limit reached. Try again later.');
        }

        $product = $this->client->findProduct($barcode);
        if ($product === null) {
            $ingredient->setOpenFoodFactsData(['status' => 'not_found', 'barcode' => $barcode]);
            return null;
        }

        $ingredient->setOpenFoodFactsData([
            'status' => 'found',
            'barcode' => $product->barcode,
            'name' => $product->name,
            'brands' => $product->brands,
            'allergen_codes' => $product->allergenCodes,
            'allergen_label' => $product->allergenLabel,
            'has_allergen_data' => $product->hasAllergenData,
            'source_url' => $product->sourceUrl,
        ]);

        if ($product->allergenCodes !== []
            && $ingredient->getAllergenReviewStatus() === AllergenReviewStatus::VERIFIED
            && $this->normalizeAllergens($ingredient->getVerifiedAllergens() ?? []) !== $this->normalizeAllergens($product->allergenCodes)
        ) {
            $ingredient->reviewAllergens(
                null,
                'Open Food Facts data conflicts with staff verification',
                AllergenReviewStatus::CONFLICT,
            );
        }

        return $product;
    }

    /** @param array<string, mixed>|null $data */
    private function productFromCache(?array $data, string $barcode): ?OpenFoodFactsProduct
    {
        if ($data === null || ($data['status'] ?? null) !== 'found') {
            return null;
        }

        $codes = $data['allergen_codes'] ?? [];
        if (!is_array($codes)) {
            $codes = [];
        }

        return new OpenFoodFactsProduct(
            $barcode,
            is_string($data['name'] ?? null) ? $data['name'] : null,
            is_string($data['brands'] ?? null) ? $data['brands'] : null,
            array_values(array_filter($codes, 'is_string')),
            is_string($data['allergen_label'] ?? null) ? $data['allergen_label'] : null,
            ($data['has_allergen_data'] ?? false) === true,
            is_string($data['source_url'] ?? null) ? $data['source_url'] : 'https://world.openfoodfacts.org/product/'.$barcode,
        );
    }

    /** @param list<string> $allergens
     *  @return list<string>
     */
    private function normalizeAllergens(array $allergens): array
    {
        $allergens = array_map(static fn (string $value): string => strtolower(trim($value)), $allergens);
        $allergens = array_values(array_unique($allergens));
        sort($allergens);
        return $allergens;
    }
}
