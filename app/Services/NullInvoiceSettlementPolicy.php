<?php

namespace App\Services;

use App\Contracts\InvoiceSettlementPolicy;
use App\Enums\InvoiceStatusEnum;
use App\Models\Company;
use App\Models\Invoice;

/**
 * O comportamento histórico: todo status é escolhido à mão, `payment_date` e
 * `exchange_rate` são do formulário e qualquer fatura pode ser apagada.
 */
class NullInvoiceSettlementPolicy implements InvoiceSettlementPolicy
{
    /**
     * @return list<InvoiceStatusEnum>
     */
    public function manualStatuses(Company $company, ?Invoice $invoice): array
    {
        return InvoiceStatusEnum::cases();
    }

    public function managesSettlement(Company $company): bool
    {
        return false;
    }

    public function deletionRefusal(Invoice $invoice): ?string
    {
        return null;
    }
}
