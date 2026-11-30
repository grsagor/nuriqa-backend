<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cleans product photos with the PhotoRoom Image Editing API (removes the background, puts the item
 * on a plain white one). A "sandbox_" key is free to use; a live key is billed per image.
 */
class PhotoRoomService
{
    public function isConfigured(): bool
    {
        return filled(config('services.photoroom.api_key'));
    }

    /**
     * @return array{content: string, mime: string}
     *
     * @throws RuntimeException when PhotoRoom is not configured or the call fails
     */
    public function cleanBackground(UploadedFile $image): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('PhotoRoom is not configured.');
        }

        $response = Http::withHeaders(['x-api-key' => config('services.photoroom.api_key')])
            ->acceptJson()
            ->timeout(60)
            ->attach('imageFile', file_get_contents($image->getRealPath()), $image->getClientOriginalName())
            ->post(config('services.photoroom.url'), [
                'background.color' => 'FFFFFF',
                'outputSize' => '1500x1500',
                'padding' => '0.1',
                'format' => 'jpg',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('PhotoRoom request failed with status '.$response->status().': '.mb_substr($response->body(), 0, 300));
        }

        return [
            'content' => $response->body(),
            'mime' => $response->header('Content-Type') ?: 'image/jpeg',
        ];
    }

    /**
     * Virtual try-on: puts the garment on the person in the shopper's photo.
     *
     * @param  string[]  $productImagePaths  absolute paths; the first is the main image, the rest are extra angles
     * @return array{content: string, mime: string}
     *
     * @throws RuntimeException when PhotoRoom is not configured or the call fails
     */
    public function tryOn(array $productImagePaths, UploadedFile $personPhoto, ?string $prompt = null): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('PhotoRoom is not configured.');
        }

        $request = Http::withHeaders(['x-api-key' => config('services.photoroom.api_key')])
            ->acceptJson()
            ->timeout(90)
            ->attach('imageFile', file_get_contents($productImagePaths[0]), basename($productImagePaths[0]))
            ->attach('virtualModel.model.custom.imageFile', file_get_contents($personPhoto->getRealPath()), $personPhoto->getClientOriginalName());

        foreach (array_slice($productImagePaths, 1, 3) as $i => $path) {
            $request->attach("virtualModel.additionalProductImages[{$i}].imageFile", file_get_contents($path), basename($path));
        }

        $fields = [
            'virtualModel.mode' => 'ai.auto',
            'virtualModel.pose' => 'standing',
            'virtualModel.size' => 'PORTRAIT_HD_3_2',
        ];
        if (filled($prompt)) {
            $fields['virtualModel.prompt'] = $prompt;
        }

        $response = $request->post(config('services.photoroom.url'), $fields);

        if (! $response->successful()) {
            throw new RuntimeException('PhotoRoom try-on failed with status '.$response->status().': '.mb_substr($response->body(), 0, 300));
        }

        return [
            'content' => $response->body(),
            'mime' => $response->header('Content-Type') ?: 'image/png',
        ];
    }
}
