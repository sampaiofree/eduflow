<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PartnerPage;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\EnrollmentWebhook;
use App\Models\EnrollmentWebhookPurchase;
use App\Models\Plan;
use App\Services\EnrollmentWebhookSettings;
use App\Services\EnrollmentWriter;
use App\Services\KavooEnrollment;
use App\Services\PaymentOfferWriter;
use App\Services\SchoolContext;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;
use Livewire\WithPagination;

class PartnerPayments extends PartnerPage
{
    use WithPagination;

    protected static string|\UnitEnum|null $navigationGroup = SchoolResource::FINANCE_NAVIGATION_GROUP;

    protected static ?int $navigationSort = -2;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?string $title = 'Pagamentos';

    protected string $view = 'filament.pages.partner-payments';

    public ?int $plan = null;

    public string $product = '';

    public string $offer = '';

    public static function canAccess(): bool
    {
        $school = app(SchoolContext::class)->currentPartner();

        return $school && auth()->user()->can('manageIntegrations', $school);
    }

    public function mount(): void
    {
        parent::mount();
        $this->plan = request()->integer('plan') ?: null;
    }

    private function connection(): EnrollmentWebhook
    {
        return $this->school()->enrollmentWebhooks()->where('provider', 'kavoo')->firstOrFail();
    }

    public function connect(): void
    {
        app(KavooEnrollment::class)->connect($this->school());
    }

    public function testAgain(): void
    {
        app(EnrollmentWebhookSettings::class)->startTest($this->connection());
    }

    public function activate(): void
    {
        app(EnrollmentWebhookSettings::class)->activate($this->connection(), true);
    }

    public function retry(int $purchaseId): void
    {
        $school = $this->school();
        $purchase = EnrollmentWebhookPurchase::where('school_id', $school->id)->whereIn('status', ['partial', 'pending'])->findOrFail($purchaseId);
        app(EnrollmentWriter::class)->retryWebhookPurchase($school->enrollmentWebhooks()->findOrFail($purchase->enrollment_webhook_id), $purchaseId);
    }

    public function link(): void
    {
        $school = $this->school();
        $plan = Plan::where('school_id', $school->id)->findOrFail($this->plan);
        app(PaymentOfferWriter::class)->save($school, ['connection_id' => $this->connection()->id, 'course_id' => $plan->course_id, 'plan_id' => $plan->id, 'payment_platform' => 'Kavoo', 'identification_strategy' => 'product_offer', 'external_product_id' => $this->product, 'external_offer_id' => $this->offer]);
        $this->reset('product', 'offer');
        Notification::make()->title('Oferta vinculada')->success()->send();
    }

    protected function getViewData(): array
    {
        $school = $this->school();
        $hook = $school->enrollmentWebhooks()->where('provider', 'kavoo')->first();
        $settings = app(EnrollmentWebhookSettings::class);
        $samples = $hook ? Cache::get($settings->sampleKey($hook, 'kavoo')) : null;
        $plans = Plan::where('school_id', $school->id)->where('checkout_mode', '!=', 'pix')->whereHas('course', fn ($q) => $q->where('school_id', $school->id)->where('status', '!=', 'archived'))->with('course')->orderBy('name')->get();
        $purchases = EnrollmentWebhookPurchase::where('school_id', $school->id)->whereIn('status', ['partial', 'pending'])->latest('id')->paginate(15);

        return compact('school', 'hook', 'samples', 'plans', 'purchases') + [
            'url' => $hook ? $settings->url($hook) : null, 'canActivate' => $hook && ! $hook->enabled && $settings->canActivate($hook),
            'links' => $school->paymentOfferMappings()->with('plan')->where('purpose', 'enrollment')->get(),
        ];
    }
}
