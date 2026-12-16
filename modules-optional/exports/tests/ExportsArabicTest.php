<?php

declare(strict_types=1);

namespace Modules\Exports\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Exports\Testing\ExportsHelpers;
use Tests\TestCase;

/** Exports answers in Arabic, and an export asked for in Arabic has Arabic headings on a right-to-left sheet. */
final class ExportsArabicTest extends TestCase
{
    use ExportsHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootExports();
        $this->withHeader('Accept-Language', 'ar');
    }

    public function test_the_answers_and_the_file_are_arabic(): void
    {
        $admin = $this->superAdmin();

        $this->api('GET', '/admin/exports/lists', $admin)->assertOk()->assertJsonFragment(['title' => 'المستخدمون']);

        $this->export($admin, 'users')->assertCreated()->assertJsonPath('message', 'بدأ التصدير. ستجده في قائمة ملفات التصدير الخاصة بك.');

        $export = $this->latestExport();
        $this->assertSame('ar', $export->locale);
        $this->assertContains('الاسم', $this->sheet($export)[0]);

        $zip = new \ZipArchive;
        $zip->open(Storage::disk('local')->path($export->file_path));
        $this->assertMatchesRegularExpression('/rightToLeft="(1|true)"/', (string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();

        $this->export($admin, 'users', ['colour' => 'red'])->assertStatus(422)
            ->assertJsonPath('message', 'لا يوجد في هذه القائمة عامل تصفية باسم colour.');
    }
}
