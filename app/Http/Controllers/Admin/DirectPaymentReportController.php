<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PaymentTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class DirectPaymentReportController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'customer' => ['nullable', 'string', 'max:120'],
            'auction' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['pending', 'delivered', 'failed', 'refund_review'])],
        ]);

        $query = PaymentTransaction::query()
            ->where('payload->purpose', 'auction_entry_fee')
            ->with(['user', 'method'])
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->when(filled($filters['customer'] ?? null), function ($query) use ($filters): void {
                $term = '%'.addcslashes(trim($filters['customer']), '%_\\').'%';
                $query->whereHas('user', fn ($user) => $user
                    ->where('name', 'like', $term)
                    ->orWhere('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('email', 'like', $term));
            })
            ->when(filled($filters['auction'] ?? null), function ($query) use ($filters): void {
                $term = '%'.addcslashes(trim($filters['auction']), '%_\\').'%';
                $query->where(fn ($inner) => $inner
                    ->where('payload->auction_reference', 'like', $term)
                    ->orWhere('payload->auction_slug', 'like', $term)
                    ->orWhere('payload->auction_id', 'like', $term));
            })
            ->when(($filters['status'] ?? '') === 'pending', fn ($query) => $query->whereIn('status', ['pending', 'pending_review']))
            ->when(($filters['status'] ?? '') === 'delivered', fn ($query) => $query
                ->where('status', 'succeeded')->whereNotNull('payload->bid_reference')->where('payload->refund_required', false))
            ->when(($filters['status'] ?? '') === 'failed', fn ($query) => $query->whereIn('status', ['failed', 'discrepancy']))
            ->when(($filters['status'] ?? '') === 'refund_review', fn ($query) => $query->where('payload->refund_required', true))
            ->latest('id');

        return view('admin.finance.direct-payments', [
            'payments' => $query->paginate(30)->withQueryString(),
            'filters' => $filters + ['from' => '', 'to' => '', 'customer' => '', 'auction' => '', 'status' => ''],
        ]);
    }

    public function bulkDelete(Request $request)
    {
        abort_unless($request->user()->canAdmin('direct-payments.read'), 403);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['required', 'integer', 'distinct', 'exists:payment_transactions,id'],
        ]);

        $deleted = DB::transaction(function () use ($data, $request): int {
            $payments = PaymentTransaction::query()->whereIn('id', $data['ids'])->orderBy('id')->lockForUpdate()->get();
            if ($payments->count() !== count($data['ids'])
                || $payments->contains(fn ($payment) => ($payment->payload['purpose'] ?? '') !== 'auction_entry_fee')) {
                throw ValidationException::withMessages(['ids' => 'Only direct-payment transactions can be deleted from this report.']);
            }

            $notDeletable = $payments->first(fn ($payment) => ! $this->isResolved($payment));
            if ($notDeletable) {
                throw ValidationException::withMessages([
                    'ids' => 'Pending, disputed, or refund-review payments cannot be permanently deleted. Resolve them first.',
                ]);
            }

            foreach ($payments as $payment) {
                $this->auditPaymentDeletion($payment, $request);
                $payment->delete();
            }

            return $payments->count();
        });

        return redirect()->route('admin.direct-payments.index')
            ->with('success', $deleted.' direct-payment record(s) permanently deleted. The deletion audit entries remain.');
    }

    private function isResolved(PaymentTransaction $payment): bool
    {
        return $payment->status === 'failed'
            || ($payment->status === 'succeeded'
                && filled($payment->payload['bid_reference'] ?? null)
                && empty($payment->payload['refund_required']));
    }

    private function auditPaymentDeletion(PaymentTransaction $payment, Request $request): void
    {
        AuditLog::query()->create([
            'user_id' => $request->user()->id,
            'action' => 'direct_payment.permanently_deleted',
            'auditable_type' => PaymentTransaction::class,
            'auditable_id' => $payment->id,
            'before' => [
                'reference' => $payment->reference,
                'status' => $payment->status,
                'user_id' => $payment->user_id,
                'payment_method' => $payment->method?->code,
                'amount' => (string) $payment->amount,
                'charged_amount' => (string) $payment->charged_amount,
                'currency' => $payment->currency,
                'provider_reference' => $payment->provider_reference,
                'auction_reference' => $payment->payload['auction_reference'] ?? null,
                'bid_reference' => $payment->payload['bid_reference'] ?? null,
                'bid_amount' => $payment->payload['bid_amount'] ?? null,
            ],
            'after' => ['deleted_by' => $request->user()->id, 'permanent' => true],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);
    }
}
