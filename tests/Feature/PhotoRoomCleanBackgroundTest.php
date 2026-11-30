<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class PhotoRoomCleanBackgroundTest extends TestCase
{
    use RefreshDatabase;

    private function individual(): User
    {
        $role = Role::firstOrCreate(['name' => 'Individual']);

        return User::factory()->create(['role_id' => $role->id]);
    }

    public function test_returns_the_cleaned_image(): void
    {
        config(['services.photoroom.api_key' => 'sandbox_test']);
        Http::fake(['image-api.photoroom.com/*' => Http::response('PNGDATA', 200, ['Content-Type' => 'image/png'])]);

        $res = $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($this->individual()))
            ->post('/api/v1/images/clean-background', ['image' => UploadedFile::fake()->image('a.jpg')]);

        $res->assertOk();
        $this->assertSame('PNGDATA', $res->getContent());
        Http::assertSent(fn ($r) => $r->hasHeader('x-api-key', 'sandbox_test'));
    }

    public function test_reports_a_friendly_error_when_photoroom_fails(): void
    {
        config(['services.photoroom.api_key' => 'sandbox_test']);
        Http::fake(['image-api.photoroom.com/*' => Http::response('nope', 500)]);

        $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($this->individual()))
            ->post('/api/v1/images/clean-background', ['image' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])
            ->assertStatus(502);
    }

    public function test_requires_login_and_a_key(): void
    {
        $this->postJson('/api/v1/images/clean-background')->assertUnauthorized();

        config(['services.photoroom.api_key' => null]);
        $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($this->individual()))
            ->post('/api/v1/images/clean-background', ['image' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])
            ->assertStatus(503);
    }

    private function productWithPhoto(): \App\Models\Product
    {
        $rel = 'uploads/products/tryon_test.jpg';
        @mkdir(public_path('uploads/products'), 0755, true);
        file_put_contents(public_path($rel), UploadedFile::fake()->image('p.jpg')->get());
        $this->beforeApplicationDestroyed(fn () => @unlink(public_path($rel)));

        return \App\Models\Product::forceCreate(['owner_id' => $this->individual()->id, 'title' => 'Blue shirt', 'type' => 'seller', 'condition' => 'used', 'thumbnail' => $rel, 'price' => 5]);
    }

    public function test_try_on_sends_the_product_and_the_shoppers_photo(): void
    {
        config(['services.photoroom.api_key' => 'sandbox_test']);
        Http::fake(['image-api.photoroom.com/*' => Http::response('RESULT', 200, ['Content-Type' => 'image/png'])]);
        $product = $this->productWithPhoto();

        $res = $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($this->individual()))
            ->post("/api/v1/products/{$product->id}/try-on", ['photo' => UploadedFile::fake()->image('me.jpg')]);

        $res->assertOk();
        $this->assertSame('RESULT', $res->getContent());
        Http::assertSent(fn ($r) => str_contains($r->body(), 'virtualModel.mode') && str_contains($r->body(), 'virtualModel.model.custom.imageFile'));
    }

    public function test_try_on_needs_login_and_is_capped_per_day(): void
    {
        $product = $this->productWithPhoto();
        $this->postJson("/api/v1/products/{$product->id}/try-on")->assertUnauthorized();

        config(['services.photoroom.api_key' => 'sandbox_test']);
        Http::fake(['image-api.photoroom.com/*' => Http::response('R', 200, ['Content-Type' => 'image/png'])]);
        $user = $this->individual();
        \Illuminate\Support\Facades\Cache::put('try-on:'.$user->id.':'.now()->format('Y-m-d'), 10, now()->endOfDay());

        $this->withHeader('Authorization', 'Bearer '.JWTAuth::fromUser($user))
            ->post("/api/v1/products/{$product->id}/try-on", ['photo' => UploadedFile::fake()->image('me.jpg')], ['Accept' => 'application/json'])
            ->assertStatus(429);
        Http::assertNothingSent();
    }
}
