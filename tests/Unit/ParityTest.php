<?php

declare(strict_types=1);

use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Phone\Phone;
use Capibr\Phone\PhoneInfo;

/*
 * Paridade entre linguagens: spec/phone.json, na raiz do repositório, é lido por este
 * arquivo, por packages/js/phone/tests/parity.test.ts e pelos testes de paridade de Python
 * e Java. Inclua ou altere casos só nesse JSON.
 */

/**
 * Sobe a partir de $start até o spec/$file mais próximo, para o teste funcionar em
 * qualquer cópia do pacote (o Infection o roda a partir de um diretório temporário).
 */
function phoneSpecPath(string $start, string $file): string
{
    $dir = $start;
    while (!is_file($dir . '/spec/' . $file)) {
        $parent = dirname($dir);
        if ($parent === $dir) {
            throw new RuntimeException("spec/{$file} not found above {$start}");
        }
        $dir = $parent;
    }

    return $dir . '/spec/' . $file;
}

/**
 * @var array{
 *     document: string,
 *     cases: list<array{
 *         input: string,
 *         valid: bool,
 *         reason?: string,
 *         normalized: string,
 *         formatted: string,
 *         e164: string,
 *         info?: array{type: string, ddd: string|null, uf: string|null},
 *     }>,
 * } $spec
 */
$spec = json_decode((string) file_get_contents(phoneSpecPath(__DIR__, 'phone.json')), true, 512, JSON_THROW_ON_ERROR);

describe('Parity: spec/phone.json, same answers in PHP and TypeScript', function () use ($spec) {
    it('is the phone spec', function () use ($spec) {
        expect($spec['document'])->toBe('phone')
            ->and($spec['cases'])->not->toBeEmpty();
    });

    foreach ($spec['cases'] as $i => $case) {
        $verb = $case['valid'] ? 'accepts' : 'rejects';
        $name = sprintf('case %d %s %s', $i, $verb, json_encode($case['input'], JSON_THROW_ON_ERROR));

        it($name, function () use ($case) {
            $result = Phone::validateValue($case['input']);
            $info = array_key_exists('info', $case) ? new PhoneInfo(...$case['info']) : null;
            $meta = $info === null ? null : new DocumentMeta(uf: $info->uf, type: $info->type);

            expect($result->valid)->toBe($case['valid'])
                ->and($result->reason?->value)->toBe($case['reason'] ?? null)
                ->and($result->normalized)->toBe($case['normalized'])
                ->and(Phone::stripValue($case['input']))->toBe($case['normalized'])
                ->and(Phone::formatValue($case['input']))->toBe($case['formatted'])
                ->and(Phone::formatE164Value($case['input']))->toBe($case['e164'])
                ->and(Phone::infoValue($case['input']))->toEqual($info)
                ->and($result->meta)->toEqual($meta);
        });
    }
});
