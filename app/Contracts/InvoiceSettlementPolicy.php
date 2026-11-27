<?php

namespace App\Contracts;

use App\Enums\InvoiceStatusEnum;
use App\Models\Company;
use App\Models\Invoice;

/**
 * Quem decide como uma fatura chega a "paga" e quando ela pode ser apagada.
 *
 * POR QUE ELE EXISTE: neste produto (aberto) o usuário marca o status à mão e informa
 * `payment_date` e `exchange_rate` no próprio formulário. Uma distribuição com razão de
 * recebimentos é dona desses campos e dos status derivados dele, então precisa recusar
 * o gesto manual. Este contrato é o ponto onde aquela distribuição religa.
 */
interface InvoiceSettlementPolicy
{
    /**
     * Status que o usuário pode escolher à mão, além do status atual, que o chamador
     * sempre mantém. `$invoice` nulo = fatura nova.
     *
     * @return list<InvoiceStatusEnum>
     */
    public function manualStatuses(Company $company, ?Invoice $invoice): array;

    /** Se `payment_date` e `exchange_rate` pertencem a outro módulo. */
    public function managesSettlement(Company $company): bool;

    /** Motivo para recusar a exclusão, ou null. */
    public function deletionRefusal(Invoice $invoice): ?string;
}
