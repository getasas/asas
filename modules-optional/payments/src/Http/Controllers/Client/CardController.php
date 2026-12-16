<?php

declare(strict_types=1);

namespace Modules\Payments\Http\Controllers\Client;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Payments\Exceptions\CardNotAllowed;
use Modules\Payments\Models\PaymentCard;

/**
 * The customer's saved cards (payments.saved-cards = on): list what is on file and delete a card. A card is added by
 * paying with `save_card` and `consent` (POST /client/payments). Never returns the token. Deleting forgets the token
 * here; the gateway keeps its own copy until it is removed in its dashboard.
 */
class CardController
{
    public function index(Request $request): JsonResponse
    {
        $this->assertOn();

        return json(PaymentCard::query()->where('user_id', $request->user()->getKey())->orderByDesc('id')->get()->map(fn (PaymentCard $card) => self::present($card))->all());
    }

    public function destroy(Request $request, int $card): JsonResponse
    {
        $this->assertOn();

        $found = PaymentCard::query()->where('user_id', $request->user()->getKey())->find($card) ?? throw CardNotAllowed::notFound();
        $found->delete();

        return json(null, __('Card deleted.'));
    }

    /** @return array<string, mixed> */
    public static function present(PaymentCard $card): array
    {
        return [
            'id'           => $card->getKey(),
            'brand'        => $card->brand,
            'last4'        => $card->last4,
            'exp_month'    => $card->exp_month,
            'exp_year'     => $card->exp_year,
            'expired'      => $card->isExpired(),
            'consented_at' => $card->consented_at?->toIso8601String(),
        ];
    }

    private function assertOn(): void
    {
        if (config('payments.saved_cards') !== 'on') {
            throw CardNotAllowed::off();
        }
    }
}
