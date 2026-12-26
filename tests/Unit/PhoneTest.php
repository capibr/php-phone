<?php

declare(strict_types=1);

use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Exceptions\ValidationException;
use Capibr\Ddd\Ddd;
use Capibr\Phone\Phone;
use Capibr\Phone\PhoneInfo;
use Capibr\Phone\ShortCodes;

function phoneReason(string $value): ?string
{
    return (new Phone($value))->validate()->reason?->value;
}

describe('Phone validation', function () {
    it('accepts every area code in force, landline and mobile', function () {
        foreach (Ddd::all() as $entry) {
            expect((new Phone("{$entry->ddd}23456789"))->info())->toEqual(new PhoneInfo('landline', $entry->ddd, $entry->uf))
                ->and((new Phone("{$entry->ddd}987654321"))->info())->toEqual(new PhoneInfo('mobile', $entry->ddd, $entry->uf));
        }
    });

    it('checks the first digit of the user code: 2 to 6 (8 digits), 7 to 9 (9 digits)', function () {
        foreach (str_split('0123456789') as $d) {
            $landline = $d >= '2' && $d <= '6' ? null : 'invalid_format';
            $mobile = $d >= '7' ? null : 'invalid_format';
            expect(phoneReason("11{$d}2345678"))->toBe($landline)
                ->and(phoneReason("11{$d}23456789"))->toBe($mobile);
        }
        expect(phoneReason('1112345678'))->toBe('invalid_format')
            ->and(phoneReason('1172345678'))->toBe('invalid_format')
            ->and(phoneReason('11612345789'))->toBe('invalid_format')
            ->and(phoneReason('11198765432'))->toBe('invalid_format');
    });

    it('tells satellite (700) from mobile', function () {
        expect((new Phone('11700123456'))->info()?->type)->toBe('satellite')
            ->and((new Phone('11701234567'))->info()?->type)->toBe('mobile')
            ->and((new Phone('11770012345'))->info()?->type)->toBe('mobile')
            ->and((new Phone('70700123456'))->info())->toBeNull();
    });

    it('reports an area code that is not in force as unknown_uf', function () {
        foreach (['10', '20', '23', '30', '52', '56', '90'] as $ddd) {
            expect(phoneReason("{$ddd}987654321"))->toBe('unknown_uf');
        }
    });

    it('checks the format before the area code', function () {
        expect(phoneReason('20187654321'))->toBe('invalid_format');
    });

    it('accepts the non-geographic series only after 0, with 7 more digits', function () {
        expect((new Phone('08001234567'))->info()?->type)->toBe('toll_free')
            ->and((new Phone('03001234567'))->info()?->type)->toBe('shared_cost')
            ->and((new Phone('03031234567'))->info()?->type)->toBe('shared_cost')
            ->and((new Phone('05001234567'))->info()?->type)->toBe('donation')
            ->and((new Phone('09001234567'))->info()?->type)->toBe('premium_rate')
            ->and(phoneReason('0800123456'))->toBe('wrong_length')
            ->and(phoneReason('080012345678'))->toBe('invalid_format')
            ->and(phoneReason('0800123456789'))->toBe('wrong_length')
            ->and(phoneReason('0800'))->toBe('invalid_format')
            ->and(phoneReason('0123456789'))->toBe('wrong_length')
            ->and((new Phone('03011234567'))->strip())->toBe('3011234567')
            ->and((new Phone('08011234567'))->strip())->toBe('8011234567');
    });

    it('accepts every designated short code and nothing else of 3 to 5 digits', function () {
        foreach (['emergency' => ShortCodes::EMERGENCY, 'public_utility' => ShortCodes::PUBLIC_UTILITY] as $type => $codes) {
            foreach ($codes as $code) {
                expect((new Phone($code))->info())->toEqual(new PhoneInfo($type, null, null));
            }
        }
        expect(phoneReason('120'))->toBe('invalid_format')
            ->and(phoneReason('1031'))->toBe('invalid_format')
            ->and(phoneReason('10399'))->toBe('invalid_format')
            ->and(phoneReason('999'))->toBe('invalid_format')
            ->and(phoneReason('0100'))->toBe('invalid_format')
            ->and(phoneReason('01331'))->toBe('invalid_format')
            ->and(phoneReason('12'))->toBe('wrong_length')
            ->and(phoneReason('199999'))->toBe('wrong_length');
    });

    it('rejects other lengths', function () {
        expect(phoneReason(''))->toBe('wrong_length')
            ->and(phoneReason('23456789'))->toBe('wrong_length')
            ->and(phoneReason('987654321'))->toBe('wrong_length')
            ->and(phoneReason('119876543210'))->toBe('wrong_length')
            ->and(phoneReason('1198765432101'))->toBe('wrong_length');
    });

    it('rejects any character it does not drop', function () {
        foreach (['_', '/', ',', '+', '#', '*', "\0", "\u{a0}", "\u{2028}", "\u{ff15}", "\u{85}"] as $other) {
            expect(phoneReason("11987654321{$other}"))->toBe('invalid_format');
        }
        expect(phoneReason('+1 202 555 0100'))->toBe('invalid_format')
            ->and(phoneReason('+055 11 98765-4321'))->toBe('invalid_format');
    });
});

describe('Phone::strip()', function () {
    it('drops ASCII whitespace, dots, hyphens and parentheses', function () {
        foreach (["\t", "\n", "\v", "\f", "\r", ' ', '.', '-', '(', ')'] as $sep) {
            expect((new Phone("11{$sep}98765{$sep}4321"))->strip())->toBe('11987654321');
        }
    });

    it('drops +55 wherever the rest leads', function () {
        expect(Phone::stripValue('+5511987654321'))->toBe('11987654321')
            ->and(Phone::stripValue('+55190'))->toBe('190')
            ->and(Phone::stripValue('+55'))->toBe('')
            ->and(Phone::stripValue('+5'))->toBe('+5')
            ->and(Phone::stripValue('+65511987654321'))->toBe('+65511987654321');
    });

    it('drops a bare 55 only before 10 or 11 digits', function () {
        expect(Phone::stripValue('551123456789'))->toBe('1123456789')
            ->and(Phone::stripValue('5511987654321'))->toBe('11987654321')
            ->and(Phone::stripValue('55987654321'))->toBe('55987654321')
            ->and(Phone::stripValue('5523456789'))->toBe('5523456789')
            ->and(Phone::stripValue('55119876543210'))->toBe('55119876543210')
            ->and(Phone::stripValue('x5511987654321'))->toBe('x5511987654321')
            ->and(Phone::stripValue('5511987654321x'))->toBe('5511987654321x');
    });

    it('drops 0 and a carrier selection code (two digits from 1 to 9) before 10 or 11 digits', function () {
        expect(Phone::stripValue('0211123456789'))->toBe('1123456789')
            ->and(Phone::stripValue('02111987654321'))->toBe('11987654321')
            ->and(Phone::stripValue('0991123456789'))->toBe('1123456789')
            ->and(Phone::stripValue('0101123456789'))->toBe('0101123456789')
            ->and(Phone::stripValue('0011123456789'))->toBe('0011123456789')
            ->and(Phone::stripValue('021119876543210'))->toBe('021119876543210')
            ->and(Phone::stripValue('x0211123456789'))->toBe('x0211123456789')
            ->and(Phone::stripValue('0211123456789x'))->toBe('0211123456789x');
    });

    it('drops the national prefix 0 alone before 10 or 11 digits', function () {
        expect(Phone::stripValue('01123456789'))->toBe('1123456789')
            ->and(Phone::stripValue('011987654321'))->toBe('11987654321')
            ->and(Phone::stripValue('0123456789'))->toBe('0123456789')
            ->and(Phone::stripValue('x01123456789'))->toBe('x01123456789')
            ->and(Phone::stripValue('01123456789x'))->toBe('01123456789x');
    });

    it('keeps the 0 of a non-geographic number', function () {
        expect(Phone::stripValue('0800 123 4567'))->toBe('08001234567')
            ->and(Phone::stripValue('0303 123 4567'))->toBe('03031234567');
    });
});

describe('Phone::format() and formatE164()', function () {
    it('applies the national masks', function () {
        expect(Phone::formatValue('1123456789'))->toBe('(11) 2345-6789')
            ->and(Phone::formatValue('9123456789'))->toBe('(91) 2345-6789')
            ->and(Phone::formatValue('91987654321'))->toBe('(91) 98765-4321')
            ->and(Phone::formatValue('11987654321'))->toBe('(11) 98765-4321')
            ->and(Phone::formatValue('08001234567'))->toBe('0800 123 4567')
            ->and(Phone::formatValue('190'))->toBe('190');
    });

    it('leaves a value that fits no mask stripped', function () {
        expect(Phone::formatValue('0123456789'))->toBe('0123456789')
            ->and(Phone::formatValue('1198765432'))->toBe('(11) 9876-5432')
            ->and(Phone::formatValue('11234567890'))->toBe('(11) 23456-7890')
            ->and(Phone::formatValue('119876543210'))->toBe('119876543210')
            ->and(Phone::formatValue('080012345678'))->toBe('(80) 01234-5678')
            ->and(Phone::formatValue('0800123456789'))->toBe('0800123456789')
            ->and(Phone::formatValue('x1123456789'))->toBe('x1123456789')
            ->and(Phone::formatValue('1123456789x'))->toBe('1123456789x')
            ->and(Phone::formatValue("1123456789\n"))->toBe('(11) 2345-6789');
    });

    it('writes +55 before a number with an area code only', function () {
        expect(Phone::formatE164Value('(11) 2345-6789'))->toBe('+551123456789')
            ->and(Phone::formatE164Value('11987654321'))->toBe('+5511987654321')
            ->and(Phone::formatE164Value('0800 123 4567'))->toBe('08001234567')
            ->and(Phone::formatE164Value('190'))->toBe('190')
            ->and(Phone::formatE164Value('987654321'))->toBe('987654321')
            ->and(Phone::formatE164Value('119876543210'))->toBe('119876543210')
            ->and(Phone::formatE164Value('x1123456789'))->toBe('x1123456789')
            ->and(Phone::formatE164Value('1123456789x'))->toBe('1123456789x');
    });
});

describe('Phone::info() and meta', function () {
    it('is null for an invalid number', function () {
        expect(Phone::infoValue('2345-6789'))->toBeNull();
    });

    it('is null for a value accepted by the allow list only', function () {
        $t = (new Phone('123'))->allowList(['123']);
        expect($t->isValid())->toBeTrue()
            ->and($t->validate()->meta)->toBeNull()
            ->and($t->info())->toBeNull();
    });

    it('carries the type and the state in meta', function () {
        $meta = Phone::validateValue('(61) 3333-4444')->meta;
        expect($meta?->type)->toBe('landline')
            ->and($meta?->uf)->toBe('DF')
            ->and(Phone::validateValue('0800 123 4567')->meta?->uf)->toBeNull()
            ->and(Phone::isValidValue('(11) 98765-4321'))->toBeTrue()
            ->and(Phone::isValidValue('(11) 18765-4321'))->toBeFalse();
    });
});

describe('Phone lists and exceptions', function () {
    it('denyList() and allowList() compare in national form', function () {
        expect((new Phone('+55 11 98765-4321'))->denyList(['11987654321'])->validate()->reason)->toBe(ReasonCode::Denied)
            ->and((new Phone('(11) 1234-5678'))->allowList(['011 1234 5678'])->isValid())->toBeTrue();
    });

    it('validateOrFail() throws with the document name and the reason', function () {
        (new Phone('11987654321'))->validateOrFail();
        try {
            (new Phone('(20) 98765-4321'))->validateOrFail();
            $this->fail('no exception');
        } catch (ValidationException $e) {
            expect($e->document)->toBe('phone')
                ->and($e->reason)->toBe(ReasonCode::UnknownUf);
        }
    });
});
