<?php

namespace App\Enums;

/** Payment options (BRD FEM-06): online gateway methods plus the manual-entry options an admin can record a gift under. */
enum PaymentMethodEnum: string
{
    case CARD = 'card';
    case BANK_TRANSFER = 'bank_transfer';
    case WIRE_TRANSFER = 'wire_transfer';
    case CASH = 'cash';
    case CHECK = 'check';
    case MOBILE_WALLET = 'mobile_wallet';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::CARD => 'Card',
            self::BANK_TRANSFER => 'Bank Transfer',
            self::WIRE_TRANSFER => 'Wire Transfer',
            self::CASH => 'Cash',
            self::CHECK => 'Check',
            self::MOBILE_WALLET => 'Mobile Wallet',
        };
    }

    /**
     * Normalizes a gateway's own channel vocabulary (Paystack: card/bank/bank_transfer/ussd/qr/
     * mobile_money/eft; Stripe: card/us_bank_account/sepa_debit/...) down to our fixed set. An
     * unrecognized channel returns null rather than guessing - better than mislabeling it.
     */
    public static function fromGatewayChannel(?string $channel): ?self
    {
        return match ($channel) {
            'card' => self::CARD,
            'bank', 'bank_transfer', 'eft', 'us_bank_account', 'sepa_debit', 'bacs_debit' => self::BANK_TRANSFER,
            'mobile_money' => self::MOBILE_WALLET,
            default => null,
        };
    }
}
