<?php

declare(strict_types=1);

/*
 * Generates PHP DTOs for the RAG Document API from its OpenAPI contract.
 *
 *   php scripts/generate-contract-dtos.php           regenerate
 *   php scripts/generate-contract-dtos.php --check    fail if the committed
 *                                                    output is out of date
 *
 * The portal never hand-writes the shape of another service's payloads: the
 * contract in contract/rag-openapi.json is the single source of truth, and CI
 * runs --check so the two can never silently drift apart.
 */

const CONTRACT = __DIR__.'/../contract/rag-openapi.json';
const OUT_DIR = __DIR__.'/../app/Rag/Contract';
const NAMESPACE_NAME = 'App\\Rag\\Contract';

/** Schemas that describe a multipart body; the gateway attaches the file itself. */
const SKIP = ['Body_upload_document_v1_documents_post'];

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'] ?? [];
$check = in_array('--check', $arguments, true);

$spec = json_decode((string) file_get_contents(CONTRACT), true, flags: JSON_THROW_ON_ERROR);
$schemas = $spec['components']['schemas'];
ksort($schemas);

$files = [];

foreach ($schemas as $name => $schema) {
    if (in_array($name, SKIP, true)) {
        continue;
    }

    $files[$name.'.php'] = isset($schema['enum'])
        ? renderEnum($name, $schema)
        : renderClass($name, $schema);
}

if ($check) {
    exit(checkUpToDate($files) ? 0 : 1);
}

write($files);

/**
 * @param  array<string, string>  $files
 */
function write(array $files): void
{
    foreach (glob(OUT_DIR.'/*.php') ?: [] as $stale) {
        unlink($stale);
    }

    foreach ($files as $filename => $contents) {
        file_put_contents(OUT_DIR.'/'.$filename, $contents);
        echo "generated app/Rag/Contract/{$filename}\n";
    }

    echo count($files).' file(s) generated from '.basename(CONTRACT)."\n";
}

/**
 * @param  array<string, string>  $files
 */
function checkUpToDate(array $files): bool
{
    $onDisk = [];
    foreach (glob(OUT_DIR.'/*.php') ?: [] as $path) {
        $onDisk[basename($path)] = (string) file_get_contents($path);
    }

    ksort($onDisk);
    ksort($files);

    if ($onDisk === $files) {
        echo 'Generated DTOs are up to date with '.basename(CONTRACT).".\n";

        return true;
    }

    fwrite(STDERR, 'Generated DTOs are out of date with '.basename(CONTRACT).".\n");

    foreach (array_diff(array_keys($files), array_keys($onDisk)) as $missing) {
        fwrite(STDERR, "  missing: {$missing}\n");
    }

    foreach (array_diff(array_keys($onDisk), array_keys($files)) as $extra) {
        fwrite(STDERR, "  unexpected: {$extra}\n");
    }

    foreach (array_intersect(array_keys($files), array_keys($onDisk)) as $shared) {
        if ($files[$shared] !== $onDisk[$shared]) {
            fwrite(STDERR, "  changed: {$shared}\n");
        }
    }

    fwrite(STDERR, "Run: php scripts/generate-contract-dtos.php\n");

    return false;
}

/**
 * @param  array{enum: list<string>, description?: string}  $schema
 */
function renderEnum(string $name, array $schema): string
{
    $cases = '';
    foreach ($schema['enum'] as $value) {
        $caseName = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', (string) $value) ?? '');

        if ($caseName === '' || ctype_digit($caseName[0])) {
            $caseName = 'VALUE_'.$caseName;
        }

        $cases .= "    case {$caseName} = '{$value}';\n";
    }

    return fileHeader($schema['description'] ?? null)
        ."enum {$name}: string\n{\n".rtrim($cases, "\n")."\n}\n";
}

/**
 * @param  array<string, mixed>  $schema
 */
function renderClass(string $name, array $schema): string
{
    $required = $schema['required'] ?? [];
    $properties = $schema['properties'] ?? [];
    ksort($properties);

    // Required properties first so optional ones can carry a default.
    $ordered = [];
    foreach ($properties as $wire => $property) {
        if (in_array($wire, $required, true)) {
            $ordered[$wire] = $property;
        }
    }
    foreach ($properties as $wire => $property) {
        if (! in_array($wire, $required, true)) {
            $ordered[$wire] = $property;
        }
    }

    $fields = [];
    foreach ($ordered as $wire => $property) {
        $fields[] = field($wire, $property, in_array($wire, $required, true));
    }

    $constructor = '';
    foreach ($fields as $f) {
        if ($f['docType'] !== null) {
            $constructor .= "        /** @var {$f['docType']} */\n";
        }
        $constructor .= "        public {$f['phpType']} \${$f['property']}{$f['default']},\n";
    }

    $from = '';
    foreach ($fields as $f) {
        $from .= "            {$f['property']}: {$f['hydrate']},\n";
    }

    // An optional property that is null is left out of the payload entirely.
    // "absent" and "null" are not the same thing on the wire: FastAPI rejects
    // {"history": null} for a field that defaults to an empty list, while
    // omitting it is exactly how you ask for that default.
    $required = array_values(array_filter($fields, fn (array $f): bool => ! $f['optional']));
    $optional = array_values(array_filter($fields, fn (array $f): bool => $f['optional']));

    $to = '';
    foreach ($required as $f) {
        $to .= "            '{$f['wire']}' => {$f['serialize']},\n";
    }

    if ($optional === []) {
        $toArrayBody = "        return [\n".$to."        ];\n";
    } else {
        $toArrayBody = "        \$data = [\n".$to."        ];\n";

        foreach ($optional as $f) {
            $toArrayBody .= "\n        if (\$this->{$f['property']} !== null) {\n"
                ."            \$data['{$f['wire']}'] = {$f['serializeNonNull']};\n"
                ."        }\n";
        }

        $toArrayBody .= "\n        return \$data;\n";
    }

    return fileHeader($schema['description'] ?? null)
        ."final readonly class {$name}\n"
        ."{\n"
        ."    public function __construct(\n"
        .$constructor
        ."    ) {\n    }\n\n"
        ."    /**\n     * @param array<string, mixed> \$data\n     */\n"
        ."    public static function fromArray(array \$data): self\n"
        ."    {\n        return new self(\n".$from."        );\n    }\n\n"
        ."    /**\n     * @return array<string, mixed>\n     */\n"
        ."    public function toArray(): array\n"
        ."    {\n".$toArrayBody."    }\n"
        ."}\n";
}

/**
 * @param  array<string, mixed>  $property
 * @return array{wire: string, property: string, phpType: string, docType: string|null, default: string, optional: bool, hydrate: string, serialize: string, serializeNonNull: string}
 */
function field(string $wire, array $property, bool $required): array
{
    $name = camel($wire);
    [$schema, $nullable] = unwrapNullable($property);
    $nullable = $nullable || ! $required;

    $accessor = "\$data['{$wire}']";
    $self = "\$this->{$name}";
    $docType = null;

    if (isset($schema['$ref'])) {
        $class = basename((string) $schema['$ref']);
        $isEnum = isEnumRef($class);
        $phpType = $class;
        $hydrate = $isEnum ? "{$class}::from({$accessor})" : "{$class}::fromArray({$accessor})";
        $serialize = $isEnum ? "{$self}->value" : "{$self}->toArray()";
    } elseif (($schema['type'] ?? null) === 'array') {
        $itemRef = $schema['items']['$ref'] ?? null;

        if ($itemRef !== null) {
            $class = basename((string) $itemRef);
            $phpType = 'array';
            $docType = "list<{$class}>";
            $hydrate = "array_values(array_map({$class}::fromArray(...), {$accessor}))";
            $serialize = "array_map(fn ({$class} \$item): array => \$item->toArray(), {$self})";
        } else {
            $phpType = 'array';
            $docType = 'list<'.scalarDocType($schema['items'] ?? []).'>';
            $hydrate = "array_values({$accessor})";
            $serialize = $self;
        }
    } elseif (($schema['type'] ?? null) === 'object') {
        $phpType = 'array';
        $docType = 'array<string, mixed>';
        $hydrate = $accessor;
        $serialize = $self;
    } elseif (($schema['type'] ?? null) === 'string' && ($schema['format'] ?? null) === 'date-time') {
        $phpType = '\\DateTimeImmutable';
        $hydrate = "new \\DateTimeImmutable({$accessor})";
        $serialize = "{$self}->format(DATE_ATOM)";
    } elseif (isset($schema['type'])) {
        $phpType = scalarPhpType($schema['type']);
        $cast = $phpType === 'mixed' ? '' : "({$phpType}) ";
        $hydrate = "{$cast}{$accessor}";
        $serialize = $self;
    } else {
        $phpType = 'mixed';
        $hydrate = $accessor;
        $serialize = $self;
    }

    // Nullable describes the type; only an optional property gets a default.
    // Conflating them would place "= null" on a required parameter that is
    // sorted ahead of other required ones.
    $hasDefault = ! $required;

    // Valid only where the value is known not to be null, which is how an
    // optional property is written: inside a guard that already checked.
    $serializeNonNull = $serialize;

    if ($nullable) {
        if ($hydrate === $accessor) {
            // No cast to apply, so a null coalesce is enough and reads better.
            $hydrate = "{$accessor} ?? null";
        } else {
            $hydrate = "isset({$accessor}) ? {$hydrate} : null";
        }

        if ($phpType !== 'mixed') {
            $phpType = '?'.$phpType;
            $docType = $docType !== null ? $docType.'|null' : null;
            $serialize = nullSafeSerialize($serialize, $self);
        }
    }

    return [
        'wire' => $wire,
        'property' => $name,
        'phpType' => $phpType,
        'docType' => $docType,
        'default' => $hasDefault ? ' = null' : '',
        'optional' => $hasDefault,
        'hydrate' => $hydrate,
        'serialize' => $serialize,
        'serializeNonNull' => $serializeNonNull,
    ];
}

function nullSafeSerialize(string $serialize, string $self): string
{
    if ($serialize === $self) {
        return $self;
    }

    // "$this->x->toArray()" / "->value" / "->format(...)" null-guard inline.
    if (str_contains($serialize, $self.'->')) {
        return str_replace($self.'->', $self.'?->', $serialize);
    }

    // Anything else wraps the property, e.g. array_map(..., $this->detail).
    return "{$self} === null ? null : {$serialize}";
}

/**
 * @param  array<string, mixed>  $property
 * @return array{0: array<string, mixed>, 1: bool}
 */
function unwrapNullable(array $property): array
{
    if (! isset($property['anyOf'])) {
        return [$property, false];
    }

    $nullable = false;
    $concrete = [];

    foreach ($property['anyOf'] as $variant) {
        if (($variant['type'] ?? null) === 'null') {
            $nullable = true;

            continue;
        }

        $concrete[] = $variant;
    }

    if (count($concrete) > 1) {
        // Silently casting to the first variant would corrupt payloads without
        // anything failing. The generator has to grow to handle this instead.
        throw new RuntimeException(
            'Cannot express an anyOf union of '.count($concrete).' concrete types; extend the generator.'
        );
    }

    return [$concrete[0] ?? [], $nullable];
}

function isEnumRef(string $class): bool
{
    static $enums = null;

    if ($enums === null) {
        $spec = json_decode((string) file_get_contents(CONTRACT), true, flags: JSON_THROW_ON_ERROR);
        $enums = [];
        foreach ($spec['components']['schemas'] as $name => $schema) {
            if (isset($schema['enum'])) {
                $enums[] = $name;
            }
        }
    }

    return in_array($class, $enums, true);
}

function scalarPhpType(string $type): string
{
    return match ($type) {
        'integer' => 'int',
        'number' => 'float',
        'boolean' => 'bool',
        'string' => 'string',
        default => 'mixed',
    };
}

/**
 * @param  array<string, mixed>  $schema
 */
function scalarDocType(array $schema): string
{
    if (isset($schema['anyOf'])) {
        $types = array_map(
            fn (array $variant): string => scalarPhpType((string) ($variant['type'] ?? 'mixed')),
            $schema['anyOf'],
        );

        return implode('|', array_unique($types));
    }

    return scalarPhpType((string) ($schema['type'] ?? 'mixed'));
}

function camel(string $value): string
{
    return lcfirst(str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $value))));
}

function fileHeader(?string $description): string
{
    $doc = '';

    if ($description !== null && $description !== '') {
        $doc = "/**\n * ".str_replace("\n", "\n * ", trim($description))."\n */\n";
    }

    return "<?php\n\ndeclare(strict_types=1);\n\n"
        ."// Generated from contract/rag-openapi.json by scripts/generate-contract-dtos.php.\n"
        ."// Do not edit by hand — run the generator instead.\n\n"
        .'namespace '.NAMESPACE_NAME.";\n\n"
        .($doc !== '' ? $doc : '');
}
