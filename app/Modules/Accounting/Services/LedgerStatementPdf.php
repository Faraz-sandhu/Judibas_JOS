<?php

namespace App\Modules\Accounting\Services;

use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LedgerStatementPdf
{
    public static function download(Request $request, int $company, array $statement)
    {
        // The report controller supplies the already-authorized, filtered ledger
        // and integer-minor-unit balances. Presentation must not recalculate it.
        $account = $request->filled('account_id')
            ? DB::table('accounting_accounts')->where('company_id', $company)->where('id', $request->integer('account_id'))->first()
            : null;
        $party = null;
        if ($account || $request->filled('party_id')) {
            $party = DB::table('accounting_parties')->where('company_id', $company)
                ->when($account, fn ($q) => $q->where('account_id', $account->id))
                ->when($request->filled('party_id'), fn ($q) => $q->where('id', $request->integer('party_id')))
                ->orderBy('id')->first();
        }
        $currency = Ledger::book($company)->currency;
        $generated = now()->setTimezone('Asia/Karachi');
        $data = $statement + [
            'companyName' => DB::table('communication_companies')->where('id', $company)->value('name'),
            'account' => $account,
            'accountTitle' => $account?->name ?? $party?->name ?? 'All ledger accounts',
            'accountNumber' => $account?->code ?? 'All accounts',
            'accountType' => $account ? $account->account_type.' / '.$account->root_type : 'All account types',
            'accountOpened' => $account?->created_at ? Carbon::parse($account->created_at)->format('d-M-y') : null,
            'address' => $party?->address,
            'phone' => $party?->phone,
            'currency' => $currency,
            'currencyLabel' => $currency === 'PKR' ? 'Pak Rupees (PKR)' : $currency,
            'from' => Carbon::parse($request->input('from'))->format('d-M-y'),
            'to' => Carbon::parse($request->input('to'))->format('d-M-y'),
            'generated' => $generated->format('d-m-y  h:i A').' PKT',
            'printedBy' => \App\Services\PlatformAccess::super($request) ? 'Super Admin' : ($request->user()?->name ?? 'Authorized user'),
        ];

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('accounting.ledger-statement-pdf', $data)->render());
        $pdf->setPaper('a4', 'landscape');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text(653, 74, '{PAGE_NUM} of {PAGE_COUNT}', $font, 8, [0.12, 0.12, 0.12]);
        $canvas->page_text(26, $canvas->get_height() - 23, 'Judibas Accounting | Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7, [0.4, 0.4, 0.4]);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="accounting-ledger.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
