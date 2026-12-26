<?php

declare(strict_types=1);

namespace Capibr\Phone;

use Capibr\Core\Contracts\AbstractValidatableDocument;
use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Contracts\ValidationResult;
use Capibr\Core\Exceptions\ValidationException;
use Capibr\Core\Support\Random;
use Capibr\Ddd\Ddd;
use Capibr\Ddd\DddInfo;

/**
 * Valida números de telefone brasileiros pelo plano de numeração da Anatel (Resolução
 * Anatel 749/2022): números com código de área (fixo, celular, satélite), números não
 * geográficos (0300, 0303, 0500, 0800, 0900) e códigos curtos designados (190, 192 e outros).
 *
 * A entrada pode trazer o código do país (+55), o prefixo nacional 0, um código de seleção
 * de prestadora (0 21 11 ...), espaços em branco ASCII, pontos, hífens e parênteses.
 *
 * Tipos de número (o `type` do meta e de {@see PhoneInfo}): landline (código de
 * usuário de 8 dígitos começando com 2 a 6), mobile (9 dígitos começando com 7, 8 ou 9),
 * satellite (9 dígitos começando com 700), shared_cost (0300, 0303), donation (0500),
 * toll_free (0800), premium_rate (0900), emergency e public_utility (códigos curtos designados).
 *
 * Use como objeto (`(new Phone($value))->validate()`, com listas de permissão e de bloqueio)
 * ou pelos atalhos estáticos, que espelham os auxiliares do TypeScript:
 *
 * | PHP                                          | TypeScript                 |
 * | -------------------------------------------- | -------------------------- |
 * | `Phone::validateValue($v)`                | `validate(v)`              |
 * | `Phone::isValidValue($v)`                 | `isValid(v)`               |
 * | `Phone::infoValue($v)`                    | `info(v)`                  |
 * | `Phone::formatValue($v)`                  | `format(v)`                |
 * | `Phone::formatE164Value($v)`              | `formatE164(v)`            |
 * | `Phone::stripValue($v)`                   | `strip(v)`                 |
 * | `Phone::generate($type, $ddd, $formatted)`| `generate(type, ddd, f)`   |
 *
 * @api
 */
final class Phone extends AbstractValidatableDocument
{
    /** Todos os tipos de número, como `type` os nomeia. */
    public const TYPES = [
        'landline',
        'mobile',
        'satellite',
        'shared_cost',
        'donation',
        'toll_free',
        'premium_rate',
        'emergency',
        'public_utility',
    ];

    /**
     * Séries dos códigos não geográficos (Código Não Geográfico, 10 dígitos discados depois do
     * prefixo nacional 0), Resolução Anatel 749/2022, art. 18.
     */
    private const NON_GEOGRAPHIC = [
        '300' => 'shared_cost',
        '303' => 'shared_cost',
        '500' => 'donation',
        '800' => 'toll_free',
        '900' => 'premium_rate',
    ];

    /** Valida $value e devolve o resultado completo (valid, reason, normalized, meta). */
    public static function validateValue(string $value): ValidationResult
    {
        return (new self($value))->validate();
    }

    /** True quando $value é um telefone brasileiro válido, com ou sem máscara. */
    public static function isValidValue(string $value): bool
    {
        return (new self($value))->isValid();
    }

    /** Tipo, código de área e estado de um número válido, ou null quando não é válido. */
    public static function infoValue(string $value): ?PhoneInfo
    {
        return (new self($value))->info();
    }

    /**
     * Forma nacional: (11) 2345-6789, (11) 98765-4321, 0800 123 4567 (melhor esforço: um valor
     * que não cabe em nenhuma máscara volta limpo).
     */
    public static function formatValue(string $value): string
    {
        return (new self($value))->format();
    }

    /** Forma E.164 (+5511987654321) para números com código de área; os demais voltam limpos. */
    public static function formatE164Value(string $value): string
    {
        return (new self($value))->formatE164();
    }

    /**
     * Forma nacional sem separadores: remove espaços em branco, pontos, hífens, parênteses, o
     * código do país e o prefixo nacional (com ou sem código de seleção de prestadora).
     */
    public static function stripValue(string $value): string
    {
        return (new self($value))->strip();
    }

    /**
     * Gera um número válido do tipo informado, para dados de teste.
     *
     * Celulares começam com 9 e fixos com 2 a 5, as faixas em uso; o plano também reserva
     * 7 e 8 (celular) e 6 (fixo) para uso futuro.
     *
     * @param string $type Um de {@see self::TYPES} (padrão 'mobile').
     * @param int|string|null $ddd O código de área para fixo, celular e satélite; sorteado
     *                             quando null. Ignorado pelos outros tipos.
     * @param bool $formatted Quando true, devolve a forma nacional ({@see format()}).
     * @throws ValidationException (motivo unknown_uf) Quando $ddd não é um Código Nacional em vigor.
     * @throws \InvalidArgumentException Quando $type não é um de {@see self::TYPES}.
     */
    public static function generate(string $type = 'mobile', int|string|null $ddd = null, bool $formatted = false): string
    {
        $value = self::draw($type, $ddd);

        return $formatted ? (new self($value))->format() : $value;
    }

    /**
     * Tipo, código de área e estado de um número válido; null quando o número não é válido ou
     * foi aceito só pela lista de permissão (o que não prova nada sobre o formato dele).
     */
    public function info(): ?PhoneInfo
    {
        $result = $this->validate();
        if ($result->meta === null) {
            return null;
        }
        /** @var string $type */
        $type = $result->meta->type;

        return new PhoneInfo(
            $type,
            self::hasAreaCode($type) ? substr($result->normalized, 0, 2) : null,
            $result->meta->uf,
        );
    }

    /**
     * O número na forma E.164 (+5511987654321) quando tem código de área; qualquer outro valor
     * volta como {@see strip()} o devolve (melhor esforço, não valida).
     */
    public function formatE164(): string
    {
        $n = $this->strip();

        return preg_match('/^[1-9]\d{9,10}$/', $n) === 1 ? '+55' . $n : $n;
    }

    protected function documentName(): string
    {
        return 'phone';
    }

    /**
     * Leva o número à forma nacional: remove espaços em branco ASCII, pontos, hífens e
     * parênteses, depois o código do país (+55, ou 55 antes de 10 ou 11 dígitos), o prefixo
     * nacional 0 com código de seleção de prestadora (0 + 2 dígitos antes de 10 ou 11 dígitos)
     * ou sozinho (antes de 10 ou 11 dígitos). Um número não geográfico mantém o 0. Qualquer
     * outro caractere é mantido, para que a validação o aponte como invalid_format.
     */
    protected function sanitize(string $value): string
    {
        $s = preg_replace('/[\x09-\x0D\x20().\-]/', '', $value) ?? '';
        if (str_starts_with($s, '+55')) {
            return substr($s, 3);
        }
        if (preg_match('/^55\d{10,11}$/', $s) === 1) {
            return substr($s, 2);
        }
        if (preg_match('/^0[1-9]{2}\d{10,11}$/', $s) === 1) {
            return substr($s, 3);
        }
        if (preg_match('/^0\d{10,11}$/', $s) === 1 && !self::isNonGeographic($s)) {
            return substr($s, 1);
        }

        return $s;
    }

    protected function doValidate(): ?ReasonCode
    {
        $n = $this->sanitize($this->raw());
        $length = strlen($n);

        if (preg_match('/\D/', $n) === 1) {
            return ReasonCode::InvalidFormat;
        }

        // Códigos curtos: 3 dígitos (art. 13), alguns com dígitos de extensão (art. 14, § 3º).
        if ($length >= 3 && $length <= 5) {
            return self::shortCodeType($n) !== null ? null : ReasonCode::InvalidFormat;
        }

        // Um número que ainda começa com 0 só pode ser não geográfico (art. 18).
        if (str_starts_with($n, '0')) {
            return self::isNonGeographic($n) ? null : ReasonCode::WrongLength;
        }

        // Código de área + código de usuário de 8 dígitos começando com 2 a 6 (art. 11), ou +
        // código de usuário de 9 dígitos começando com 7, 8 ou 9 (art. 12).
        $pattern = match ($length) {
            10 => '/^[2-6]/',
            11 => '/^[7-9]/',
            default => null,
        };
        if ($pattern === null) {
            return ReasonCode::WrongLength;
        }
        if (preg_match($pattern, substr($n, 2)) !== 1) {
            return ReasonCode::InvalidFormat;
        }

        return Ddd::info(substr($n, 0, 2)) === null ? ReasonCode::UnknownUf : null;
    }

    /** Tipo de um número válido e o estado do seu código de área, quando tem um. */
    protected function extractMeta(string $normalized): DocumentMeta
    {
        $type = self::typeOf($normalized);
        // Um número válido com código de área tem um código em vigor, então info() não é null aqui.
        /** @var DddInfo|null $area */
        $area = self::hasAreaCode($type) ? Ddd::info(substr($normalized, 0, 2)) : null;

        return new DocumentMeta(uf: $area?->uf, type: $type);
    }

    /**
     * Forma nacional: (11) 2345-6789, (11) 98765-4321, 0800 123 4567; um código curto ou um
     * valor que não cabe em nenhuma máscara volta como {@see strip()} o devolve.
     */
    protected function mask(string $stripped): string
    {
        return preg_replace(
            ['/^([1-9]\d)(\d{4})(\d{4})$/', '/^([1-9]\d)(\d{5})(\d{4})$/', '/^(0\d{3})(\d{3})(\d{4})$/'],
            ['($1) $2-$3', '($1) $2-$3', '$1 $2 $3'],
            $stripped,
        ) ?? $stripped;
    }

    /** True para 0 + uma das séries não geográficas + 7 dígitos. */
    private static function isNonGeographic(string $value): bool
    {
        return preg_match('/^0\d{10}$/', $value) === 1 && array_key_exists(substr($value, 1, 3), self::NON_GEOGRAPHIC);
    }

    private static function hasAreaCode(string $type): bool
    {
        return $type === 'landline' || $type === 'mobile' || $type === 'satellite';
    }

    /**
     * Tipo de um número válido. Um número com código de área nunca casa com uma série não
     * geográfica nas posições 2 a 4: seu código de usuário começa com 2 a 9, e toda série
     * tem um 0 no meio.
     */
    private static function typeOf(string $n): string
    {
        return self::shortCodeType($n)
            ?? self::NON_GEOGRAPHIC[substr($n, 1, 3)]
            ?? (strlen($n) === 10 ? 'landline' : (substr($n, 2, 3) === '700' ? 'satellite' : 'mobile'));
    }

    /** Tipo de um código curto designado, ou null quando $n não é um. */
    private static function shortCodeType(string $n): ?string
    {
        return in_array($n, ShortCodes::EMERGENCY, true)
            ? 'emergency'
            : (in_array($n, ShortCodes::PUBLIC_UTILITY, true) ? 'public_utility' : null);
    }

    private static function draw(string $type, int|string|null $ddd): string
    {
        $shortCodes = match ($type) {
            'emergency' => ShortCodes::EMERGENCY,
            'public_utility' => ShortCodes::PUBLIC_UTILITY,
            default => [],
        };
        if ($shortCodes !== []) {
            return $shortCodes[Random::randomInt(0, count($shortCodes) - 1)];
        }

        $series = array_keys(array_filter(self::NON_GEOGRAPHIC, fn (string $t): bool => $t === $type));
        if ($series !== []) {
            return '0' . $series[Random::randomInt(0, count($series) - 1)] . Random::randomDigits(7);
        }

        if ($type !== 'mobile' && $type !== 'landline' && $type !== 'satellite') {
            throw new \InvalidArgumentException('phone: unknown type ' . json_encode($type, JSON_THROW_ON_ERROR));
        }

        $area = self::areaCode($ddd);
        if ($type === 'mobile') {
            return $area . '9' . Random::randomDigits(8);
        }

        return $type === 'landline'
            ? $area . Random::randomInt(2, 5) . Random::randomDigits(7)
            : $area . '700' . Random::randomDigits(6);
    }

    /** O código de área informado, já verificado, ou um sorteado entre os em vigor. */
    private static function areaCode(int|string|null $ddd): string
    {
        if ($ddd === null) {
            $codes = Ddd::all();

            return $codes[Random::randomInt(0, count($codes) - 1)]->ddd;
        }
        $entry = Ddd::info($ddd);
        if ($entry === null) {
            throw new ValidationException('phone', ReasonCode::UnknownUf, (string) $ddd);
        }

        return $entry->ddd;
    }
}
