<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingDiscountClaim;
use App\Models\HousekeepingPhoto;
use App\Models\Payment;
use App\Models\RefundRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicStorageMediaServingTest extends TestCase
{
    use RefreshDatabase;

    public function test_proof_and_media_urls_are_root_relative_across_all_models(): void
    {
        $payment = new Payment(['proof_path' => 'payments/sample-receipt.jpg']);
        $claim = new BookingDiscountClaim(['proof_path' => 'discount-proofs/senior-id.jpg']);
        $booking = new Booking(['discount_proof_path' => 'discount-proofs/pwd-id.jpg']);
        $refund = new RefundRequest(['payout_proof_path' => 'refund-proofs/payout.jpg']);
        $hkPhoto = new HousekeepingPhoto(['path' => 'housekeeping/room-check.jpg']);

        $this->assertSame('/storage/payments/sample-receipt.jpg', $payment->proofUrl());
        $this->assertSame('/storage/discount-proofs/senior-id.jpg', $claim->proofUrl());
        $this->assertSame('/storage/discount-proofs/pwd-id.jpg', $booking->discountProofUrl());
        $this->assertSame('/storage/refund-proofs/payout.jpg', $refund->proofUrl());
        $this->assertSame('/storage/housekeeping/room-check.jpg', $hkPhoto->url());
    }

    public function test_public_storage_route_serves_receipts_and_id_proofs_and_blocks_traversal(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('payments/test-receipt.jpg', 'fake-image-bytes');
        Storage::disk('public')->put('discount-proofs/test-id.png', 'fake-id-bytes');

        $this->get('/storage/payments/test-receipt.jpg')
            ->assertOk();

        $this->get('/storage/discount-proofs/test-id.png')
            ->assertOk();

        $this->get('/storage/payments/does-not-exist.jpg')
            ->assertNotFound();

        $this->get('/storage/..%2F..%2F.env')
            ->assertNotFound();
    }
}
