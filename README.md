<p align="center">
  <a href="https://capibr.github.io/bibliotecas/phone"><img src="https://raw.githubusercontent.com/capibr/.github/main/assets/brand/logo.svg" width="96" alt="Capi, a capivara da Capibr"></a>
</p>

<h1 align="center">capibr/phone</h1>

<p align="center">
  <strong>Validação, formatação e geração de telefones, pelas regras da Anatel, para PHP.</strong><br>
  Offline, sem dependências de terceiros e com a mesma API em TypeScript, Python e Java.
</p>

<p align="center">
  <a href="https://packagist.org/packages/capibr/phone"><img src="https://img.shields.io/packagist/v/capibr/phone?style=flat-square&color=1F9D55&label=packagist" alt="Versão no Packagist"></a>
  <a href="https://github.com/capibr/br/actions/workflows/ci.yml"><img src="https://img.shields.io/github/actions/workflow/status/capibr/br/ci.yml?branch=main&style=flat-square&label=CI" alt="CI"></a>
  <a href="https://github.com/capibr/br/actions/workflows/ci.yml"><img src="https://img.shields.io/badge/cobertura-100%25-1F9D55?style=flat-square" alt="Cobertura 100%"></a>
  <a href="https://www.php.net"><img src="https://img.shields.io/packagist/dependency-v/capibr/phone/php?style=flat-square&color=15402A&label=php" alt="PHP"></a>
  <a href="https://github.com/capibr/br/blob/main/packages/php/phone/LICENSE"><img src="https://img.shields.io/badge/licen%C3%A7a-MIT-0E2A1B?style=flat-square" alt="Licença MIT"></a>
</p>

<p align="center">
  <a href="https://capibr.github.io/bibliotecas/phone"><b>Documentação</b></a> ·
  <a href="https://capibr.github.io/ferramentas/#phone">Testar no navegador</a> ·
  <a href="https://github.com/capibr/br/tree/main/packages/js/phone">TypeScript</a> ·
  <a href="https://github.com/capibr/br/tree/main/packages/python/phone">Python</a> ·
  <a href="https://github.com/capibr/br/tree/main/packages/java/phone">Java</a>
</p>

<br>

Cobre fixo, celular, satélite, os números não geográficos (0300, 0303, 0500, 0800 e 0900) e os
códigos de serviços de utilidade pública e de emergência (190, 192, 193 e outros), pelo plano de
numeração da Anatel.

## Instalação

```sh
composer require capibr/phone
```

PHP 8.3 ou mais recente. Depende de
[`capibr/core`](https://github.com/capibr/br/tree/main/packages/php/core) e de
[`capibr/ddd`](https://github.com/capibr/br/tree/main/packages/php/ddd), que
traz a tabela de códigos DDD.

## Uso

Atalhos estáticos, os mesmos helpers do pacote TypeScript com o sufixo `Value`:

```php
use Capibr\Phone\Phone;

Phone::isValidValue('(11) 98765-4321');    // true
Phone::isValidValue('0 21 11 98765-4321'); // true, com o código da prestadora (CSP)
Phone::isValidValue('(11) 18765-4321');    // false

Phone::stripValue('+55 (11) 98765-4321'); // '11987654321'
Phone::formatValue('11987654321');        // '(11) 98765-4321'
Phone::formatValue('08001234567');        // '0800 123 4567'
Phone::formatE164Value('(11) 98765-4321'); // '+5511987654321'

$info = Phone::infoValue('(61) 3333-4444');
$info?->type; // 'landline'
$info?->ddd;  // '61'
$info?->uf;   // 'DF'

Phone::validateValue('(20) 98765-4321')->reason?->value; // 'unknown_uf'

Phone::generate();                        // um celular válido, de DDD sorteado
Phone::generate('landline', '11');        // um fixo do DDD 11
Phone::generate('toll_free', null, true); // um 0800, com máscara
```

Com o objeto você tem listas de permissão e de bloqueio e a versão que lança exceção:

```php
use Capibr\Core\Exceptions\ValidationException;
use Capibr\Phone\Phone;

(new Phone('+55 11 98765-4321'))->denyList(['11987654321'])->validate()->reason; // ReasonCode::Denied

try {
    (new Phone('(20) 98765-4321'))->validateOrFail();
} catch (ValidationException $e) {
    $e->reason; // ReasonCode::UnknownUf
}
```

As listas comparam na forma nacional, sem separadores, sem `+55` e sem o `0` do prefixo.

## API

| Método                                     | Devolve            | O que faz                                                                                           |
| ------------------------------------------ | ------------------ | --------------------------------------------------------------------------------------------------- |
| `Phone::isValidValue($v)`                  | `bool`             | `true` quando é um número válido                                                                    |
| `Phone::validateValue($v)`                 | `ValidationResult` | `valid`, `reason`, `normalized` e `meta` (com `type` e `uf`)                                        |
| `Phone::infoValue($v)`                     | `?PhoneInfo`       | `type`, `ddd` e `uf` de um número válido                                                            |
| `Phone::formatValue($v)`                   | `string`           | Forma nacional; o que não cabe na máscara volta sem separadores                                     |
| `Phone::formatE164Value($v)`               | `string`           | `+55` e o número, para os que têm DDD; os outros voltam sem separadores                             |
| `Phone::stripValue($v)`                    | `string`           | Forma nacional sem separadores                                                                      |
| `Phone::generate($type, $ddd, $formatted)` | `string`           | Um número válido do tipo pedido (padrão `'mobile'`), para dados de teste                            |
| `new Phone($v)`                            | `Phone`            | Mesmo comportamento, com `allowList()`, `denyList()`, `validateOrFail()`, `info()` e `formatE164()` |

Os tipos estão em `Phone::TYPES`. `generate()` lança `ValidationException` (motivo
`unknown_uf`) para um DDD que não está em vigor e `InvalidArgumentException` para um tipo
desconhecido. O DDD é ignorado nos tipos sem DDD. Os números gerados são aleatórios e podem
coincidir com o de uma pessoa real.

## O que é aceito

A entrada pode ter espaços, pontos, hífens e parênteses, o código do país (`+55`, ou `55` na
frente de 10 ou 11 dígitos), o prefixo nacional `0` e o código de seleção de prestadora (`0`
mais dois dígitos de 1 a 9 na frente de 10 ou 11 dígitos). Qualquer outro caractere torna o
número `invalid_format`.

| `type`           | Formato (depois de tirar o resto)                                             |
| ---------------- | ----------------------------------------------------------------------------- |
| `landline`       | DDD + 8 dígitos, o primeiro de 2 a 6                                          |
| `mobile`         | DDD + 9 dígitos, o primeiro 7, 8 ou 9                                         |
| `satellite`      | DDD + 9 dígitos começando com 700 (Serviço Móvel Global por Satélite)         |
| `shared_cost`    | 0300 ou 0303 + 7 dígitos                                                      |
| `donation`       | 0500 + 7 dígitos                                                              |
| `toll_free`      | 0800 + 7 dígitos                                                              |
| `premium_rate`   | 0900 + 7 dígitos                                                              |
| `emergency`      | um código da lista de emergência da Anatel (190, 192, 193, 112, 911 e outros) |
| `public_utility` | um código da lista de utilidade pública da Anatel (156, 102, 1331 e outros)   |

Os intervalos de fixo (2 a 6) e de celular (7 a 9) são os que o regulamento destina; hoje os
celulares começam com 9 e os fixos com 2 a 5, e é isso que `generate()` produz.

### Motivos de rejeição

Na ordem em que são verificados (as listas vêm antes):

| `reason`         | Quando                                                                                                                             |
| ---------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| `invalid_format` | Sobra um caractere que não é dígito, o primeiro dígito do número não cabe no tipo, ou um código de 3 a 5 dígitos não está na lista |
| `wrong_length`   | O número não tem tamanho de nenhum tipo                                                                                            |
| `unknown_uf`     | O DDD não é um Código Nacional em vigor (20, 52 e outros)                                                                          |

## Fontes

- Anatel, [Resolução nº 749, de 15 de março de 2022](https://informacoes.anatel.gov.br/legislacao/resolucoes/2022/1641-resolucao-749)
  (Regulamento de Numeração dos Serviços de Telecomunicações): art. 10 (prefixo nacional `0`,
  internacional `00`, CSP de dois dígitos), art. 11 (8 dígitos, de 2 a 6: fixo e SCM), art. 12
  (9 dígitos, 7, 8 ou 9: SMP; 700: SMGS), arts. 13 e 14 (códigos de utilidade pública `1XX`,
  designados pela Anatel, com dígitos de extensão), art. 16 (CSP com dígitos de 1 a 9) e
  art. 18 (códigos não geográficos 300, 303, 500, 800 e 900, com 10 dígitos).
- Anatel, [Serviços de Utilidade Pública e de Emergência](https://www.gov.br/anatel/pt-br/regulado/numeracao/codigos-nacionais/servicos-de-utilidade-publica-e-de-emergencia)
  (página atualizada em 22/06/2023): a lista de códigos de emergência e de utilidade pública,
  com as extensões dos códigos 103, 105 e 106. A lista está em
  `scripts/public-utility-codes.json` e `scripts/generate.php` gera `src/ShortCodes.php`.
- Os DDDs vêm de [`capibr/ddd`](https://github.com/capibr/br/tree/main/packages/php/ddd), que cita
  as próprias fontes.

## Licença

[MIT](https://github.com/capibr/br/blob/main/packages/php/phone/LICENSE) · Parte da
[Capibr](https://github.com/capibr), ferramentas abertas para o que só existe no Brasil.
