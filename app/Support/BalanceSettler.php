<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Setting;
use App\Models\SubscriptionCycle;
use App\Services\CustomerBalanceService;
use Illuminate\Support\Facades\DB;

/**
 * Pays off what a customer owes in one go, from the Terminal: the amount
 * (and any store credit) is spread over their debts OLDEST FIRST, each
 * through the normal recorder (OrderPaymentRecorder /
 * SubscriptionCyclePaymentRecorder) so every existing rule still applies --
 * no overpaying, store-credit caps, the payments cap trigger.
 *
 * All or nothing: if any one payment is refused, none are kept.
 * A part payment is fine; whatever isn't covered stays owed.
 */
class BalanceSettler
{
    public function __construct(
        protected CustomerBalanceService $balances,
        protected OrderPaymentRecorder $orderRecorder,
        protected SubscriptionCyclePaymentRecorder $cycleRecorder,
    ) {}

    /**
     * @param  array{amount: float, credit_applied?: float, method?: ?string, method_note?: ?string}  $input
     * @return array{paid: float, remaining: float, payments: int}
     *
     * @throws \RuntimeException with a user-facing message
     */
    public function settle(Customer $customer, array $input): array
    {
        $amount = round(max(0, (float) $input['amount']), 2);
        $credit = Setting::get('payment.store_credit_enabled', 'true') === 'true'
            ? round(max(0, min((float) ($input['credit_applied'] ?? 0), (float) $customer->store_credit_balance)), 2)
            : 0.0;

        $result = DB::transaction(function () use ($customer, $amount, $credit, $input) {
            // Re-read inside the transaction (with the customer row locked)
            // so two tills can't both settle the same debt.
            Customer::whereKey($customer->id)->lockForUpdate()->first();

            $items = $this->balances->outstandingItems($customer);
            $total = round($items->sum('due'), 2);

            if ($total <= 0) {
                throw new \RuntimeException('This customer doesn\'t owe anything any more.');
            }

            if ($amount + $credit <= 0) {
                throw new \RuntimeException('Enter an amount or apply store credit.');
            }

            if (round($amount + $credit, 2) > $total) {
                throw new \RuntimeException('That\'s more than they owe (GMD '.number_format($total, 2).').');
            }

            $cashLeft = $amount;
            $creditLeft = $credit;
            $paid = 0.0;
            $payments = 0;

            foreach ($items as $item) {
                if ($cashLeft <= 0 && $creditLeft <= 0) {
                    break;
                }

                $creditPart = round(min($creditLeft, $item['due']), 2);
                $cashPart = round(min($cashLeft, $item['due'] - $creditPart), 2);

                if ($creditPart + $cashPart <= 0) {
                    continue;
                }

                $line = [
                    'amount' => $cashPart,
                    'credit_applied' => $creditPart,
                    'method' => $cashPart > 0 ? ($input['method'] ?? 'cash') : null,
                    'method_note' => $input['method_note'] ?? null,
                ];

                $payment = $item['model'] instanceof Order
                    ? $this->orderRecorder->record($item['model'], $line)
                    : $this->cycleRecorder->record($item['model'], $line);

                $creditLeft = round($creditLeft - (float) $payment->credit_applied, 2);
                $cashLeft = round($cashLeft - ((float) $payment->amount - (float) $payment->credit_applied), 2);
                $paid += (float) $payment->amount;
                $payments++;
            }

            return ['paid' => round($paid, 2), 'remaining' => round($total - $paid, 2), 'payments' => $payments];
        });

        return $result;
    }
}
