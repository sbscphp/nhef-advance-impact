<?php

namespace App\Services\Fundraising;

use App\Enums\PaymentMethodEnum;
use App\Exceptions\ApiException;
use App\Helpers\LogoResolver;
use App\Models\PledgePayment;
use App\Support\Money;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders the "Download Receipt" PDF for a single successful pledge installment payment -
 * the pledge equivalent of {@see DonationReceiptService}, reusing the same
 * resources/views/pdf/donation-receipt.blade.php template (it's already generic; only the
 * few donation-specific labels are overridden here).
 */
class PledgeReceiptService
{
    public function render(PledgePayment $payment): Response
    {
        if ($payment->status !== 'successful') {
            throw new ApiException('A receipt is only available for a successful payment.', 422);
        }

        $pledge = $payment->pledge;
        $campaign = $pledge->campaign;
        $logo = LogoResolver::green();
        $logoDataUri = File::exists($logo['path'])
            ? 'data:'.$logo['mime'].';base64,'.base64_encode(File::get($logo['path']))
            : null;

        $html = view('pdf.donation-receipt', [
            'badgeLabel' => 'Pledge Payment Receipt',
            'detailsSectionTitle' => 'Pledge Payment Details',
            'dateLabel' => 'Payment Date',
            'amountLabel' => 'Total Pledge Payment Amount',
            'footerNoun' => 'pledge payment',
            'foundationName' => config('organization.foundation_name'),
            'taxId' => config('organization.tax_id'),
            'contactEmail' => config('organization.contact_email'),
            'website' => config('organization.website'),
            'logoDataUri' => $logoDataUri,
            'receiptNumber' => $payment->gateway_reference,
            'issuedAt' => now()->toFormattedDateString(),
            'amountFormatted' => Money::format($payment->amount, $payment->currency),
            'donorName' => $pledge->donorName(),
            'donorEmail' => $pledge->donorEmail(),
            'donationDate' => $payment->paid_at?->toFormattedDateString(),
            'paymentMethod' => $payment->method !== null ? PaymentMethodEnum::from($payment->method)->label() : null,
            'campaignName' => $campaign->title,
            // No donor-tier standing here: tiers are resolved off NGN donation totals only
            // ({@see DonationReceiptService::resolveTierLabel()}), not pledges.
            'tierLabel' => null,
            'taxStatement' => 'This receipt serves as an official record of your pledge payment. Please retain it for tax purposes; consult your tax advisor regarding deductibility in your jurisdiction.',
            'thankYouMessage' => 'Thank you for your generous support. Your contribution helps advance our mission and makes a real difference.',
            'executiveDirectorName' => config('organization.executive_director_name'),
            'executiveDirectorTitle' => config('organization.executive_director_title'),
        ])->render();

        $options = new Options;
        $options->set('isPhpEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'sans-serif');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return new Response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="receipt-'.$payment->gateway_reference.'.pdf"',
        ]);
    }
}
