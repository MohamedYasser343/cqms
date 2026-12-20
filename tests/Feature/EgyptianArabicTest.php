<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Feature tests: customer-facing messages are in Egyptian Arabic and every translation keeps its dynamic placeholders.
 */
class EgyptianArabicTest extends TestCase
{
    public function test_customer_facing_messages_and_validation_use_egyptian_arabic(): void
    {
        app()->setLocale('ar');
        $this->assertSame('مش مكتوب سبب', __('No reason was entered'));
        $this->assertSame('الإيميل أو كلمة السر مش صح، أو الحساب مش مفعّل.', __('auth.failed'));
        $validator = Validator::make(['amount' => -1], ['amount' => 'integer|min:0']);
        $this->assertTrue($validator->fails());
        $this->assertSame('المبلغ لازم يكون 0 على الأقل.', $validator->errors()->first('amount'));
        $this->assertSame('الموظف مستني الموافقة', __('Employee').' '.__('requested'));
    }

    public function test_arabic_catalog_preserves_all_dynamic_placeholders(): void
    {
        $translations = json_decode(file_get_contents(lang_path('ar.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach ($translations as $english => $arabic) {
            preg_match_all('/(?<!\w):[A-Za-z_]\w*/u', $english, $source);
            preg_match_all('/(?<!\w):[A-Za-z_]\w*/u', $arabic, $translated);
            $sourceTokens = array_unique($source[0]);
            $translatedTokens = array_unique($translated[0]);
            sort($sourceTokens);
            sort($translatedTokens);
            $this->assertSame($sourceTokens, $translatedTokens, $english);
            $this->assertNotSame('', trim($arabic), $english);
        }
    }
}
