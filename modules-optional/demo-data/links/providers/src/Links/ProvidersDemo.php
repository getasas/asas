<?php

declare(strict_types=1);

namespace Modules\DemoData\Links;

use Modules\Approvals\Approvals;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\DemoData\Contracts\DemoLink;
use Modules\DemoData\DemoContext;
use Modules\Providers\Models\Provider;
use Modules\Providers\Models\ProviderInvite;
use Modules\Providers\Models\ProviderMember;
use Modules\Providers\Services\MemberService;
use Modules\Providers\Services\ProviderService;

/**
 * demo-data + providers: three providers in Riyadh, Jeddah and Dammam that applied and were approved through approvals,
 * and one application in Al Khobar still waiting for the admin. With providers.members=team the Riyadh provider also
 * has a manager and a staff member (invited and accepted); with owner-only it has its owner alone.
 */
final class ProvidersDemo implements DemoLink
{
    /** key => [owner key, owner name, owner phone, owner gender, profile, approved] */
    private const PROVIDERS = [
        'riyadh-barber' => ['owner1', 'خالد الزهراني', '552000201', 'male', [
            'name_ar'                 => 'صالون الأناقة للحلاقة', 'name_en' => 'Elegance Barber Lounge',
            'description_ar'          => 'حلاقة وعناية رجالية في حي العليا بالرياض.', 'description_en' => "Men's grooming in Al Olaya, Riyadh.",
            'commercial_registration' => '1010000001', 'tax_number' => '300000000000003',
        ], true],
        'jeddah-carwash' => ['owner2', 'ماجد الحربي', '552000202', 'male', [
            'name_ar'                 => 'مغسلة النخبة المتنقلة', 'name_en' => 'Elite Mobile Car Wash',
            'description_ar'          => 'غسيل وتلميع السيارات عند باب منزلك في حي الروضة بجدة.', 'description_en' => 'Car wash and polish at your door in Al Rawdah, Jeddah.',
            'commercial_registration' => '4030000002', 'tax_number' => '300000000000013',
        ], true],
        'dammam-dental' => ['owner3', 'ريم الدوسري', '552000203', 'female', [
            'name_ar'                 => 'عيادة ابتسامة لطب الأسنان', 'name_en' => 'Smile Dental Clinic',
            'description_ar'          => 'فحص وتنظيف وتبييض الأسنان في حي الفيصلية بالدمام.', 'description_en' => 'Check-ups, cleaning and whitening in Al Faisaliyah, Dammam.',
            'commercial_registration' => '2050000003', 'tax_number' => '300000000000023',
        ], true],
        'khobar-cleaning' => ['owner4', 'عبدالله المطيري', '552000204', 'male', [
            'name_ar'                 => 'بيت النظافة للخدمات المنزلية', 'name_en' => 'Clean Home Services',
            'description_ar'          => 'تنظيف المنازل والمكاتب في الخبر.', 'description_en' => 'Home and office cleaning in Al Khobar.',
            'commercial_registration' => '2051000004', 'tax_number' => null,
        ], false],
    ];

    public function __construct(private readonly ProviderService $providers, private readonly Approvals $approvals, private readonly MemberService $members) {}

    public function name(): string
    {
        return 'providers';
    }

    public function run(DemoContext $demo): void
    {
        foreach (self::PROVIDERS as $key => [$ownerKey, $ownerName, $phone, $gender, $profile, $approved]) {
            $owner    = $demo->account($ownerKey, ($approved ? 'provider owner: ' : 'applicant (pending): ').$profile['name_en'], $ownerName, $phone, $gender);
            $provider = $this->providers->apply($owner, $profile + ['contact_phone' => '0'.$phone, 'contact_email' => $owner->email]);
            $demo->mark($provider);

            $request = ApprovalRequest::query()->where('approvable_type', $provider->getMorphClass())->where('approvable_id', $provider->getKey())
                ->where('status', ApprovalRequest::PENDING)->latest('id')->first();

            if ($request !== null) {
                $demo->mark($request);

                if ($approved) {
                    $this->approvals->approve($request, $demo->admin);
                }
            }

            $provider->refresh();

            if ($provider->status === Provider::ACTIVE) {
                $demo->providers[$key] = $provider;
            }
        }

        $note = count($demo->providers).' active providers (Riyadh, Jeddah, Dammam) and 1 application waiting for approval (Al Khobar)';

        if (MemberService::teamEnabled() && isset($demo->providers['riyadh-barber'])) {
            $this->team($demo, $demo->providers['riyadh-barber']);
            $note .= '; the Riyadh provider has a manager and a staff member';
        }

        $demo->note($note.'.');
    }

    private function team(DemoContext $demo, Provider $provider): void
    {
        $owner = $demo->users['owner1'];

        foreach ([['manager1', 'تركي السبيعي', '553000301', ProviderMember::MANAGER], ['staff1', 'ياسر العنزي', '553000302', ProviderMember::STAFF]] as [$key, $name, $phone, $memberRole]) {
            $user = $demo->account($key, $memberRole.' at '.$provider->name_en, $name, $phone);

            [$invite] = $this->members->invite($provider, $owner, $memberRole, null, $user->email);
            $member   = $this->members->acceptById($user, (int) $invite->getKey());

            $demo->mark(ProviderInvite::query()->findOrFail($invite->getKey()), $member);
        }
    }
}
