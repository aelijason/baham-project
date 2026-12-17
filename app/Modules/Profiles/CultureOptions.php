<?php

namespace App\Modules\Profiles;

final class CultureOptions
{
    public static function religions(): array
    {
        return self::options(['Islam', 'Christianity', 'Hinduism', 'Sikhism', 'Buddhism', 'Judaism', 'Zoroastrianism', 'Baháʼí Faith', 'Jainism', 'Other', 'No religious affiliation', 'Prefer not to say']);
    }

    public static function sects(): array
    {
        return self::options(['Sunni', 'Shia', 'Ibadi', 'Other', 'No specific sect', 'Prefer not to say']);
    }

    public static function traditions(): array
    {
        return self::options(['Hanafi', "Shafi'i", 'Maliki', 'Hanbali', 'Barelvi', 'Deobandi', 'Ahl-e-Hadith', 'Jafari', 'Ismaili', 'Prefer not to say']);
    }

    public static function ethnicities(): array
    {
        return self::options(['Punjabi', 'Pashtun', 'Baloch', 'Hazara', 'Sindhi', 'Saraiki', 'Brahui', 'Kashmiri', 'Muhajir', 'Hindkowan', 'Balti', 'Shina', 'Burusho', 'Wakhi', 'Chitrali', 'Tajik', 'Uzbek', 'Turkmen', 'Persian', 'Arab', 'Turkish', 'Kurdish', 'Bengali', 'Other South Asian', 'Mixed ethnicity', 'Other', 'Prefer not to say']);
    }

    public static function biradaris(): array
    {
        return self::options(['Syed', 'Sheikh', 'Rajput', 'Jatt', 'Arain', 'Awan', 'Gujjar', 'Mughal', 'Qureshi', 'Abbasi', 'Ansari', 'Malik', 'Butt', 'Mirza', 'Memon', 'Khatri', 'Khokhar', 'Gakhar', 'Sial', 'Cheema', 'Bugti', 'Marri', 'Mengal', 'Raisani', 'Rind', 'Jamali', 'Zehri', 'Bizenjo', 'Magsi', 'Domki', 'Kakar', 'Achakzai', 'Durrani', 'Ghilzai', 'Yousafzai', 'Afridi', 'Khattak', 'Tareen', 'Shinwari', 'Bangash', 'Jaghori', 'Behsud', 'Daikundi', 'Dai Zangi', 'Dai Kundi', 'Sheikh Ali', 'Polada', 'Uruzgani', 'Other', 'No specific biradari', 'Prefer not to say']);
    }

    public static function languages(): array
    {
        return self::options(['Urdu', 'English', 'Hazaragi', 'Dari', 'Persian (Farsi)', 'Pashto', 'Punjabi', 'Sindhi', 'Balochi', 'Brahui', 'Saraiki', 'Hindko', 'Kashmiri', 'Pahari', 'Potohari', 'Balti', 'Shina', 'Burushaski', 'Wakhi', 'Khowar', 'Gujarati', 'Memoni', 'Arabic', 'Turkish', 'Uzbek', 'Turkmen', 'Bengali', 'Hindi', 'French', 'German', 'Italian', 'Other', 'Prefer not to say']);
    }

    private static function options(array $values): array
    {
        return array_combine($values, $values);
    }
}
