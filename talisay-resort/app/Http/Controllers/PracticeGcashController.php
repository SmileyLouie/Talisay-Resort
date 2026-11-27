<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\PracticeWallet;
use App\Services\XenditService;
use App\Support\PracticeGcash;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The practice GCash screens a guest sees in Xendit test mode:
 * mobile number, then 4-digit PIN, then confirm the amount.
 */
class PracticeGcashController extends WebControllers
{
    private const MAX_PIN_TRIES = 5;

    public function show(Request $request, Payment $payment)
    {
        Gate::authorize('uploadProof', $payment);

        if ($leave = $this->leaveIfNotPayable($payment, $request)) {
            return $leave;
        }

        $state = $request->session()->get($this->key($payment), []);
        $wallet = ! empty($state['number']) ? PracticeWallet::where('number', $state['number'])->first() : null;
        $step = match (true) {
            ! $wallet => 'number',
            empty($state['verified']) => 'pin',
            default => 'confirm',
        };

        return view('tourist.practice-gcash', [
            'payment' => $payment->loadMissing('booking.accommodationUnit'),
            'wallet' => $wallet,
            'step' => $step,
            'from' => $this->from($request),
            'resortInfo' => $this->clientResortInfo(),
        ]);
    }

    public function number(Request $request, Payment $payment)
    {
        Gate::authorize('uploadProof', $payment);
        $request->validate(['number' => 'required|string|max:20'], ['number.required' => 'Enter your GCash mobile number.']);

        $wallet = PracticeGcash::find($request->input('number'));
        if (! $wallet) {
            return back()->withErrors(['number' => 'This number has no GCash account. Use one of the practice numbers.'])->withInput();
        }

        $request->session()->put($this->key($payment), ['number' => $wallet->number, 'verified' => false]);

        return redirect()->route('tourist.payments.gcash', ['payment' => $payment, 'from' => $this->from($request)]);
    }

    public function pin(Request $request, Payment $payment)
    {
        Gate::authorize('uploadProof', $payment);
        $request->validate(['pin' => 'required|digits:4'], ['pin.required' => 'Enter your 4-digit MPIN.', 'pin.digits' => 'Your MPIN has 4 digits.']);

        $state = $request->session()->get($this->key($payment), []);
        $wallet = ! empty($state['number']) ? PracticeWallet::where('number', $state['number'])->first() : null;
        if (! $wallet) {
            return redirect()->route('tourist.payments.gcash', ['payment' => $payment, 'from' => $this->from($request)]);
        }

        $limit = 'practice-gcash:'.$wallet->number.'|'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($limit, self::MAX_PIN_TRIES)) {
            $minutes = (int) ceil(RateLimiter::availableIn($limit) / 60);

            return back()->withErrors(['pin' => "Too many wrong tries. Try again in {$minutes} ".($minutes === 1 ? 'minute' : 'minutes').'.']);
        }

        if (! PracticeGcash::checkPin($wallet, (string) $request->input('pin'))) {
            RateLimiter::hit($limit, 600);
            $left = self::MAX_PIN_TRIES - RateLimiter::attempts($limit);

            return back()->withErrors(['pin' => $left > 0 ? "Wrong MPIN. {$left} ".($left === 1 ? 'try' : 'tries').' left.' : 'Wrong MPIN. Try again in 10 minutes.']);
        }

        RateLimiter::clear($limit);
        $request->session()->put($this->key($payment), ['number' => $wallet->number, 'verified' => true]);

        return redirect()->route('tourist.payments.gcash', ['payment' => $payment, 'from' => $this->from($request)]);
    }

    public function pay(Request $request, Payment $payment, XenditService $xendit)
    {
        Gate::authorize('uploadProof', $payment);

        if ($leave = $this->leaveIfNotPayable($payment, $request)) {
            return $leave;
        }

        $state = $request->session()->get($this->key($payment), []);
        $wallet = ! empty($state['number']) && ! empty($state['verified']) ? PracticeWallet::where('number', $state['number'])->first() : null;
        if (! $wallet) {
            return redirect()->route('tourist.payments.gcash', ['payment' => $payment, 'from' => $this->from($request)]);
        }
        if ((float) $wallet->balance < $payment->chargeAmount()) {
            return back()->withErrors(['pay' => 'Not enough balance. This wallet has ₱'.number_format((float) $wallet->balance, 2).'.']);
        }

        try {
            $xendit->payWithPracticeGcash($payment, $wallet);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['pay' => $e->getMessage()]);
        }

        $request->session()->forget($this->key($payment));

        return redirect()->route('tourist.payments.xendit-return', ['payment' => $payment->id, 'result' => 'paid', 'from' => $this->from($request)]);
    }

    public function reset(Request $request, Payment $payment)
    {
        Gate::authorize('uploadProof', $payment);
        $request->session()->forget($this->key($payment));

        return redirect()->route('tourist.payments.gcash', ['payment' => $payment, 'from' => $this->from($request)]);
    }

    private function leaveIfNotPayable(Payment $payment, Request $request)
    {
        if ($payment->status === 'success') {
            return redirect()->route('tourist.bookings')->with('success', 'This payment is already confirmed.');
        }
        if ($payment->gateway !== 'xendit_gcash' || ! PracticeGcash::enabled()) {
            return redirect()->route('tourist.payments.pay-online', $payment);
        }

        return null;
    }

    private function key(Payment $payment): string
    {
        return 'practice_gcash.'.$payment->id;
    }

    private function from(Request $request): string
    {
        return $request->input('from') === 'wizard' ? 'wizard' : 'portal';
    }
}
