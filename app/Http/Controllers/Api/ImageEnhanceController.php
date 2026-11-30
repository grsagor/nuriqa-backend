<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PhotoRoomService;
use Illuminate\Http\Request;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImageEnhanceController extends Controller
{
    /**
     * Returns a cleaned copy of the uploaded photo. Nothing is stored: the seller previews it and the
     * form then uploads whichever version they keep, through the normal product endpoints.
     */
    public function cleanBackground(Request $request, PhotoRoomService $photoRoom)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,webp|max:10000',
        ]);

        if (! $photoRoom->isConfigured()) {
            return response()->json(['success' => false, 'message' => 'Photo cleaning is not available right now.'], 503);
        }

        try {
            $result = $photoRoom->cleanBackground($request->file('image'));
        } catch (Throwable $e) {
            Log::warning('PhotoRoom background removal failed', ['user_id' => $request->user()?->id, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'We could not clean this photo. You can still use the original.'], 502);
        }

        return response($result['content'], 200, ['Content-Type' => $result['mime']]);
    }

    private const TRY_ON_DAILY_LIMIT = 10;

    /**
     * Virtual try-on: returns the product worn by the person in the shopper's photo. Nothing is stored,
     * the shopper's photo is sent to PhotoRoom only for this request. Each call costs money, so it needs a
     * login and is capped per user per day.
     */
    public function tryOn(Request $request, int $id, PhotoRoomService $photoRoom)
    {
        $request->validate([
            'photo' => 'required|image|mimes:jpeg,png,jpg,webp|max:10000',
        ]);

        $product = Product::with(['images', 'size'])->findOrFail($id);

        $paths = collect([$product->thumbnail])
            ->merge($product->images->pluck('image'))
            ->filter()
            ->unique()
            ->map(fn ($p) => public_path($p))
            ->filter(fn ($p) => is_file($p))
            ->values()
            ->all();

        if ($paths === []) {
            return response()->json(['success' => false, 'message' => 'This item has no photo to try on.'], 422);
        }

        if (! $photoRoom->isConfigured()) {
            return response()->json(['success' => false, 'message' => 'Virtual try-on is not available right now.'], 503);
        }

        $key = 'try-on:'.$request->user()->id.':'.now()->format('Y-m-d');
        if ((int) Cache::get($key, 0) >= self::TRY_ON_DAILY_LIMIT) {
            return response()->json(['success' => false, 'message' => 'You have reached today\'s try-on limit. Please try again tomorrow.'], 429);
        }

        // The size label stops the model from making every size fit the same.
        $prompt = collect([$product->title, $product->size?->name ? 'size '.$product->size->name : null])->filter()->implode(', ');

        try {
            $result = $photoRoom->tryOn($paths, $request->file('photo'), $prompt);
        } catch (Throwable $e) {
            Log::warning('PhotoRoom try-on failed', ['user_id' => $request->user()?->id, 'product_id' => $id, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'We could not create the try-on. Please try another photo.'], 502);
        }

        Cache::put($key, (int) Cache::get($key, 0) + 1, now()->endOfDay());

        return response($result['content'], 200, ['Content-Type' => $result['mime']]);
    }
}
