<?php

declare(strict_types=1);

namespace Tests\Unit;

use Modules\Verification\Support\ContactNormalizer;
use Modules\Verification\Support\PhoneRules;
use Tests\TestCase;

/**
 * Phone numbers of more than one country (option identity.phone-countries): the one stored form of a number, the
 * rule of each country the kit knows, and that the default (Saudi Arabia only) answers exactly as it always did.
 */
class PhoneCountriesTest extends TestCase
{
    protected function tearDown(): void
    {
        PhoneRules::resolveUsing(null);

        parent::tearDown();
    }

    /** The normalizer as it was before countries were configurable (Saudi Arabia only). */
    private function legacy(?string $value, ?string $phoneCode = null): ?string
    {
        $country = '966';
        $pattern = '/^5\d{8}$/';

        $code = preg_replace('/\D/', '', (string) $phoneCode) ?? '';
        if ($code !== '' && $code !== $country) {
            return null;
        }

        $digits = preg_replace('/\D/', '', (string) $value) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, $country) && preg_match($pattern, substr($digits, strlen($country)))) {
            return $digits;
        }

        $national = str_starts_with($digits, '0') ? substr($digits, 1) : $digits;

        return preg_match($pattern, $national) ? $country.$national : null;
    }

    /** @return array<string, array{0: ?string, 1: ?string}> */
    public static function inputs(): array
    {
        $values = [
            null, '', ' ', 'abc', '0', '5', '512345678', '0512345678', '+966512345678', '+966 51 234 5678', '00966512345678', '966512345678',
            '9660512345678', '+9660512345678', '512 345 678', '051234567', '05123456789', '5123456789', '+512345678', '00512345678',
            '+971501234567', '971501234567', '0501234567', '+965 5123 4567', '+20 100 123 4567', '01001234567', '+962 79 123 4567',
            '966966512345678', '966 5', '+9665', '0966512345678', '966512345678900', "٠٥١٢٣٤٥٦٧٨", '+966-51-234-5678', '(966) 512345678',
        ];
        $codes = [null, '', '966', '+966', '00966', '971', '965', '999', 'abc', ' 966 '];
        $cases = [];

        foreach ($values as $v) {
            foreach ($codes as $c) {
                $cases[json_encode([$v, $c])] = [$v, $c];
            }
        }

        return $cases;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('inputs')]
    public function test_with_the_default_every_answer_is_the_one_it_always_was(?string $value, ?string $code): void
    {
        $this->assertSame(['966'], PhoneRules::countries());
        $this->assertSame($this->legacy($value, $code), ContactNormalizer::phone($value, $code));
    }

    public function test_a_country_with_no_rule_in_the_list_is_left_out(): void
    {
        config(['verification.phone.countries' => ['999', '971', 'x', '971']]);

        $this->assertSame(['971'], PhoneRules::countries());

        config(['verification.phone.countries' => ['999']]);

        $this->assertSame(['966'], PhoneRules::countries());
        $this->assertNull(ContactNormalizer::phone('+999123456789'));
        $this->assertNull(ContactNormalizer::phone('512345678', '999'));
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> country code, a valid national number, an invalid one */
    public static function countries(): array
    {
        return [
            'Saudi Arabia' => ['966', '512345678', '412345678'],
            'UAE'          => ['971', '501234567', '511234567'],
            'Kuwait'       => ['965', '51234567', '41234567'],
            'Bahrain'      => ['973', '36123456', '16123456'],
            'Qatar'        => ['974', '33123456', '13123456'],
            'Oman'         => ['968', '91234567', '51234567'],
            'Egypt'        => ['20', '1001234567', '1301234567'],
            'Jordan'       => ['962', '791234567', '701234567'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('countries')]
    public function test_each_country_has_its_own_rule(string $code, string $valid, string $invalid): void
    {
        config(['verification.phone.countries' => [$code]]);

        $this->assertSame($code.$valid, ContactNormalizer::phone('+'.$code.$valid));
        $this->assertSame($code.$valid, ContactNormalizer::phone('00'.$code.' '.$valid));
        $this->assertSame($code.$valid, ContactNormalizer::phone($code.$valid));
        $this->assertSame($code.$valid, ContactNormalizer::phone('0'.$valid), 'a local number with the trunk 0');
        $this->assertSame($code.$valid, ContactNormalizer::phone($valid), 'a local number');
        $this->assertSame($code.$valid, ContactNormalizer::phone('+'.$code.$valid, $code));
        $this->assertNull(ContactNormalizer::phone('+'.$code.$invalid));
        $this->assertNull(ContactNormalizer::phone('0'.$invalid));
        $this->assertNull(ContactNormalizer::phone('+'.$code.$valid.'1'), 'a digit too many');
        $this->assertSame($code, PhoneRules::countryOf($code.$valid));
    }

    public function test_a_number_carries_its_own_country_when_several_are_accepted(): void
    {
        config(['verification.phone.countries' => ['966', '971', '20']]);

        $this->assertSame('971501234567', ContactNormalizer::phone('+971 50 123 4567'));
        $this->assertSame('971501234567', ContactNormalizer::phone('00971501234567'));
        $this->assertSame('971501234567', ContactNormalizer::phone('971501234567'));
        $this->assertSame('201001234567', ContactNormalizer::phone('+20 100 123 4567'));
        $this->assertSame('966512345678', ContactNormalizer::phone('+966512345678'));
        $this->assertNull(ContactNormalizer::phone('+965 5123 4567'), 'Kuwait is not in the list');
    }

    public function test_a_number_with_no_country_code_is_read_as_the_first_country_of_the_list(): void
    {
        config(['verification.phone.countries' => ['966', '971']]);
        $this->assertSame('966512345678', ContactNormalizer::phone('0512345678'));
        $this->assertSame('966500000000', ContactNormalizer::phone('500000000'));

        config(['verification.phone.countries' => ['971', '966']]);
        $this->assertSame('971500000000', ContactNormalizer::phone('0500000000'));
        $this->assertSame('971500000000', ContactNormalizer::phone('500000000'));
    }

    public function test_the_same_local_number_in_two_countries_is_two_numbers_and_one_number_written_two_ways_is_one(): void
    {
        config(['verification.phone.countries' => ['966', '971']]);

        $saudi = ContactNormalizer::phone('500000000', '966');
        $uae   = ContactNormalizer::phone('500000000', '971');

        $this->assertSame('966500000000', $saudi);
        $this->assertSame('971500000000', $uae);
        $this->assertNotSame($saudi, $uae);

        $forms = ['+971 50 000 0000', '00971500000000', '971500000000', '0500000000', '500000000', '+971-50-000-0000'];
        $this->assertCount(1, array_unique(array_map(fn ($f) => ContactNormalizer::phone($f, $f === '0500000000' || $f === '500000000' ? '971' : null), $forms)));
    }

    public function test_a_country_code_sent_beside_the_number_must_be_accepted_and_agree_with_it(): void
    {
        config(['verification.phone.countries' => ['966', '971']]);

        $this->assertSame('971501234567', ContactNormalizer::phone('+971501234567', '971'));
        $this->assertSame('971501234567', ContactNormalizer::phone('+971501234567', '+971'));
        $this->assertNull(ContactNormalizer::phone('+971501234567', '966'), 'the number is the UAE\'s');
        $this->assertNull(ContactNormalizer::phone('+966512345678', '971'));
        $this->assertNull(ContactNormalizer::phone('512345678', '965'), 'Kuwait is not in the list');
    }

    public function test_rows_stored_by_todays_rules_still_match_with_countries_added(): void
    {
        config(['verification.phone.countries' => ['966', '971', '965']]);

        foreach (['0512345678', '+966 51 234 5678', '966512345678', '512345678'] as $form) {
            $this->assertSame('966512345678', ContactNormalizer::phone($form), $form);
        }

        $this->assertSame('966', PhoneRules::countryOf('966512345678'));
    }

    public function test_a_project_can_replace_the_rules(): void
    {
        PhoneRules::resolveUsing(fn () => ['966' => '/^5\d{8}$/', '212' => '/^6\d{8}$/']);
        config(['verification.phone.countries' => ['212']]);

        $this->assertSame('212612345678', ContactNormalizer::phone('0612345678'));
        $this->assertNull(ContactNormalizer::phone('0512345678'));
    }

    public function test_the_country_of_a_stored_number(): void
    {
        config(['verification.phone.countries' => ['966', '971', '20']]);

        $this->assertSame('971', PhoneRules::countryOf('971501234567'));
        $this->assertSame('20', PhoneRules::countryOf('201001234567'));
        $this->assertNull(PhoneRules::countryOf('965512345678'));
        $this->assertNull(PhoneRules::countryOf('abc'));
    }
}
