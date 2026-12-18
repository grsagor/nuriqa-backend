<?php

namespace Tests\Feature;

use App\Mail\OtpVerificationMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationOtpDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_sends_otp_by_email_without_phone(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/signup', [
            'name' => 'Register User',
            'email' => 'register-channel@example.com',
            'password' => 'secret12',
            'password_confirmation' => 'secret12',
        ])
            ->assertStatus(201)
            ->assertJson(['success' => true]);

        Mail::assertSent(OtpVerificationMail::class, 1);
    }

    public function test_resend_otp_sends_email(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/signup', [
            'name' => 'U2',
            'email' => 'resend-otp@example.com',
            'password' => 'secret12',
            'password_confirmation' => 'secret12',
        ])->assertStatus(201);

        Mail::assertSent(OtpVerificationMail::class, 1);

        $this->postJson('/api/v1/resend-otp', [
            'identifier' => 'resend-otp@example.com',
        ])->assertOk();

        Mail::assertSent(OtpVerificationMail::class, 2);
    }
}
