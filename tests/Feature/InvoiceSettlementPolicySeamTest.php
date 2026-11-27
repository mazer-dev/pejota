<?php

namespace Tests\Feature;

use App\Contracts\InvoiceSettlementPolicy;
use App\Enums\InvoiceStatusEnum;
use App\Filament\App\Resources\InvoiceResource\Pages\CreateInvoice;
use App\Filament\App\Resources\InvoiceResource\Pages\EditInvoice;
use App\Filament\App\Resources\InvoiceResource\Pages\ListInvoices;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use App\PejotaCloud\Providers\PejotaCloudServiceProvider;
use App\Services\NullInvoiceSettlementPolicy;
use Filament\Actions\DeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\ActsInCompany;
use Tests\TestCase;

class InvoiceSettlementPolicySeamTest extends TestCase
{
    use ActsInCompany, RefreshDatabase;

    private Company $company;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $this->company = $this->actingInCompany($user);
        $this->client = Client::create(['name' => 'Acme', 'company_id' => $this->company->id]);
    }

    private function bindPolicy(
        array $manualStatuses = [],
        bool $managesSettlement = false,
        ?string $deletionRefusal = null,
        array $refusedIds = [],
    ): void {
        $this->app->instance(InvoiceSettlementPolicy::class, new class($manualStatuses, $managesSettlement, $deletionRefusal, $refusedIds) implements InvoiceSettlementPolicy
        {
            public function __construct(
                public array $manualStatuses,
                public bool $managesSettlement,
                public ?string $deletionRefusal,
                public array $refusedIds,
            ) {}

            public function manualStatuses(Company $company, ?Invoice $invoice): array
            {
                return $this->manualStatuses;
            }

            public function managesSettlement(Company $company): bool
            {
                return $this->managesSettlement;
            }

            public function deletionRefusal(Invoice $invoice): ?string
            {
                if ($this->refusedIds !== []) {
                    return in_array($invoice->id, $this->refusedIds, true) ? $this->deletionRefusal : null;
                }

                return $this->deletionRefusal;
            }
        });
    }

    private function makeInvoice(InvoiceStatusEnum $status, ?string $paymentDate = null): Invoice
    {
        return Invoice::create([
            'number' => 'INV-'.fake()->unique()->numerify('####'),
            'title' => 'Invoice',
            'status' => $status,
            'client_id' => $this->client->id,
            'due_date' => now()->toDateString(),
            'payment_date' => $paymentDate,
            'total' => 100.00,
            'currency' => 'BRL',
            'company_id' => $this->company->id,
        ]);
    }

    public function test_the_contract_resolves_and_the_open_distribution_binds_the_null_policy(): void
    {
        $this->assertInstanceOf(InvoiceSettlementPolicy::class, app(InvoiceSettlementPolicy::class));

        if (! class_exists(PejotaCloudServiceProvider::class)) {
            $this->assertInstanceOf(NullInvoiceSettlementPolicy::class, app(InvoiceSettlementPolicy::class));
        }
    }

    public function test_change_status_refuses_a_status_the_policy_withholds(): void
    {
        $this->bindPolicy(manualStatuses: [InvoiceStatusEnum::UNPAID]);
        $invoice = $this->makeInvoice(InvoiceStatusEnum::SENT);

        Livewire::test(ListInvoices::class)
            ->set('activeTab', 'all')
            ->callTableAction('change_status', $invoice, data: ['status' => InvoiceStatusEnum::PAID->value])
            ->assertHasTableActionErrors(['status']);

        $this->assertSame(InvoiceStatusEnum::SENT, $invoice->fresh()->status);
    }

    public function test_change_status_accepts_the_current_and_the_policys_statuses(): void
    {
        $this->bindPolicy(manualStatuses: [InvoiceStatusEnum::UNPAID]);
        $invoice = $this->makeInvoice(InvoiceStatusEnum::SENT);

        Livewire::test(ListInvoices::class)
            ->set('activeTab', 'all')
            ->callTableAction('change_status', $invoice, data: ['status' => InvoiceStatusEnum::UNPAID->value])
            ->assertHasNoTableActionErrors();

        $this->assertSame(InvoiceStatusEnum::UNPAID, $invoice->fresh()->status);
    }

    public function test_a_managing_policy_leaves_payment_date_untouched(): void
    {
        $this->bindPolicy(manualStatuses: [InvoiceStatusEnum::UNPAID], managesSettlement: true);
        $invoice = $this->makeInvoice(InvoiceStatusEnum::PARTIALLY_PAID, '2026-11-10');

        Livewire::test(ListInvoices::class)
            ->set('activeTab', 'all')
            ->callTableAction('change_status', $invoice, data: ['status' => InvoiceStatusEnum::UNPAID->value])
            ->assertHasNoTableActionErrors();

        $invoice->refresh();
        $this->assertSame(InvoiceStatusEnum::UNPAID, $invoice->status);
        $this->assertSame('2026-11-10', $invoice->payment_date->toDateString());
    }

    public function test_the_create_form_refuses_a_withheld_status(): void
    {
        $this->bindPolicy(manualStatuses: [InvoiceStatusEnum::DRAFT, InvoiceStatusEnum::SENT]);

        Livewire::test(CreateInvoice::class)
            ->fillForm([
                'status' => InvoiceStatusEnum::PAID->value,
                'client_id' => $this->client->id,
                'title' => 'Nova',
                'total' => 100,
            ])
            ->call('create')
            ->assertHasFormErrors(['status']);
    }

    public function test_editing_with_a_managing_policy_keeps_payment_date(): void
    {
        $this->bindPolicy(manualStatuses: [InvoiceStatusEnum::UNPAID], managesSettlement: true);
        $invoice = $this->makeInvoice(InvoiceStatusEnum::PAID, '2026-11-10');

        Livewire::test(EditInvoice::class, ['record' => $invoice->getKey()])
            ->fillForm(['title' => 'Outro titulo', 'payment_date' => '2026-12-01'])
            ->call('save')
            ->assertHasNoFormErrors();

        $invoice->refresh();
        $this->assertSame('Outro titulo', $invoice->title);
        $this->assertSame('2026-11-10', $invoice->payment_date->toDateString());
    }

    public function test_the_edit_page_delete_is_refused_with_the_policys_reason(): void
    {
        $this->bindPolicy(deletionRefusal: 'Fatura com pagamento');
        $invoice = $this->makeInvoice(InvoiceStatusEnum::PAID, '2026-11-10');

        Livewire::test(EditInvoice::class, ['record' => $invoice->getKey()])
            ->callAction(DeleteAction::class)
            ->assertNotified('Fatura com pagamento');

        $this->assertNotNull(Invoice::find($invoice->id));
    }

    public function test_bulk_delete_is_refused_whole_when_any_invoice_is_refused(): void
    {
        $a = $this->makeInvoice(InvoiceStatusEnum::SENT);
        $b = $this->makeInvoice(InvoiceStatusEnum::PAID, '2026-11-10');
        $this->bindPolicy(deletionRefusal: 'Fatura com pagamento', refusedIds: [$b->id]);

        Livewire::test(ListInvoices::class)
            ->set('activeTab', 'all')
            ->callTableBulkAction('delete', [$a, $b])
            ->assertNotified('Fatura com pagamento');

        $this->assertNotNull(Invoice::find($a->id));
        $this->assertNotNull(Invoice::find($b->id));
    }

    public function test_without_a_refusal_delete_still_works(): void
    {
        $this->bindPolicy(deletionRefusal: null);
        $invoice = $this->makeInvoice(InvoiceStatusEnum::SENT);

        Livewire::test(EditInvoice::class, ['record' => $invoice->getKey()])
            ->callAction(DeleteAction::class);

        $this->assertNull(Invoice::find($invoice->id));
    }
}
