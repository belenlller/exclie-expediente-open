<?php

namespace App\Domain\Clinical\Services;

use Google\Client;
use Google\Service\CustomSearchAPI;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class MedicationImageService
{
    protected $client;

    protected $service;

    protected $cx;

    protected $apiKey;

    public function __construct()
    {
        $this->apiKey = config('services.google.custom_search_key'); // Check env
        $this->cx = config('services.google.custom_search_cx');

        if ($this->apiKey) {
            $this->client = new Client;
            $this->client->setApplicationName('Exclie');
            $this->client->setDeveloperKey($this->apiKey);
            $this->service = new CustomSearchAPI($this->client);
        }
    }

    /**
     * Search for medication image URL.
     * Caches result for 30 days.
     */
    public function findImage(string $medicationName): ?string
    {
        if (! $this->client || ! $this->cx) {
            return null;
        }

        $cacheKey = 'med_img_'.md5(strtolower(trim($medicationName)));

        return Cache::remember($cacheKey, now()->addDays(30), function () use ($medicationName) {
            try {
                // Search for "Medicamento [Nombre] caja" to find box images
                $query = "Medicamento {$medicationName} caja";

                $optParams = [
                    'cx' => $this->cx,
                    'searchType' => 'image',
                    'num' => 1,
                    // 'imgSize' => 'medium', // Optional
                    'safe' => 'active',
                ];

                $results = $this->service->cse->listCse($query, $optParams);

                if (count($results->getItems()) > 0) {
                    return $results->getItems()[0]->link;
                }
            } catch (\Exception $e) {
                Log::warning("Google Image Search failed for {$medicationName}: ".$e->getMessage());
            }

            return null;
        });
    }
}
