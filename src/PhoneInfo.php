<?php

declare(strict_types=1);

namespace Capibr\Phone;

/**
 * O que é um número válido: seu tipo e, quando tem, o código de área e o estado.
 *
 * Espelha o formato `PhoneInfo` do TypeScript, para paridade.
 *
 * @api
 */
final readonly class PhoneInfo
{
    /**
     * @param string $type Um dos Phone::TYPES.
     * @param string|null $ddd O código de área de dois dígitos (Código Nacional), ou null para
     *                         números sem um.
     * @param string|null $uf O estado a que o código de área pertence, ou null para números sem um.
     */
    public function __construct(
        public string $type,
        public ?string $ddd,
        public ?string $uf,
    ) {
    }
}
