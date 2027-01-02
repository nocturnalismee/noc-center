<?php

namespace App\Services\Vulnerabilities;

use App\Support\Vulnerabilities\Cvss3Calculator;
use DOMDocument;
use DOMElement;
use DOMNode;
use RuntimeException;
use XMLReader;

/**
 * Streams a CloudLinux OVAL feed into normalized definitions with resolved
 * package test metadata. Unsupported test kinds mark their definition skipped
 * so callers can report limited coverage instead of a false clean result.
 */
class OvalParser
{
    private const SUPPORTED_TESTS = ['rpminfo_test', 'rpmverifyfile_test'];

    /**
     * @return array{
     *     schema_version:?string,
     *     definition_count:int,
     *     skipped_count:int,
     *     skipped_reasons:array<string,int>,
     *     definitions:list<array<string,mixed>>
     * }
     */
    public function parseFile(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("OVAL feed is not readable: {$path}");
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $reader = new XMLReader();
        if (! $reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT)) {
            libxml_use_internal_errors($previous);
            throw new RuntimeException('Unable to open OVAL XML.');
        }

        $schemaVersion = null;
        $rawDefinitions = [];
        $tests = [];
        $objects = [];
        $states = [];

        try {
            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }

                $depth = $reader->depth;
                $name = $reader->localName;

                if ($depth === 1 && $name === 'generator') {
                    $generator = $this->loadElement($reader->readOuterXml());
                    $schema = $generator ? $this->firstByLocalName($generator, 'schema_version') : null;
                    if ($schema !== null) {
                        $schemaVersion = trim($schema->textContent);
                    }
                    continue;
                }

                if ($depth !== 2) {
                    continue;
                }

                $dom = $this->loadElement($reader->readOuterXml());
                if ($dom === null) {
                    continue;
                }

                if ($name === 'definition') {
                    $rawDefinitions[] = $this->parseDefinition($dom);
                } elseif (str_ends_with($name, '_test')) {
                    $tests[$dom->getAttribute('id')] = $this->parseTest($dom, $name);
                } elseif (str_ends_with($name, '_object')) {
                    $objects[$dom->getAttribute('id')] = $this->parseObject($dom, $name);
                } elseif (str_ends_with($name, '_state')) {
                    $states[$dom->getAttribute('id')] = $this->parseState($dom, $name);
                }
            }

            $errors = libxml_get_errors();
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($errors !== []) {
            throw new RuntimeException('Invalid OVAL XML: '.trim($errors[0]->message));
        }

        $definitions = [];
        $skippedReasons = [];
        $skippedCount = 0;

        foreach ($rawDefinitions as $raw) {
            $unsupportedKinds = [];
            if ($raw['criteria'] === null) {
                $unsupportedKinds[] = 'missing_criteria';
                $criteria = null;
            } else {
                $criteria = $this->resolveCriteria($raw['criteria'], $tests, $objects, $states, $unsupportedKinds);
            }

            $skipped = $unsupportedKinds !== [];
            $skipReason = null;
            if ($skipped) {
                $skippedCount++;
                foreach (array_unique($unsupportedKinds) as $kind) {
                    $skippedReasons[$kind] = ($skippedReasons[$kind] ?? 0) + 1;
                }
                $kind = $unsupportedKinds[0] ?? 'unknown';
                $skipReason = match ($kind) {
                    'missing_criteria' => 'missing criteria',
                    'missing_object' => 'unsupported test reference: missing object',
                    'missing_reference' => 'unsupported test reference: missing reference',
                    'unsupported_state' => 'unsupported test state',
                    'unsupported_criteria' => 'unsupported criteria element',
                    default => "unsupported test: {$kind}",
                };
            }

            $definitions[] = [
                'definition_id' => $raw['definition_id'],
                'advisory_id' => $raw['advisory_id'],
                'title' => $raw['title'],
                'description' => $raw['description'],
                'severity' => $raw['severity'],
                'cvss_score' => $raw['cvss_score'],
                'cve_ids' => $raw['cve_ids'],
                'references' => $raw['references'],
                'criteria' => $criteria,
                'skipped' => $skipped,
                'skip_reason' => $skipReason,
            ];
        }

        return [
            'schema_version' => $schemaVersion,
            'definition_count' => count($definitions),
            'skipped_count' => $skippedCount,
            'skipped_reasons' => $skippedReasons,
            'definitions' => $definitions,
        ];
    }

    private function loadElement(string $xml): ?DOMElement
    {
        if (trim($xml) === '') {
            return null;
        }

        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = false;
        if (! @$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            return null;
        }

        return $dom->documentElement;
    }

    /** @return array<string,mixed> */
    private function parseDefinition(DOMElement $root): array
    {
        $metadata = $this->firstByLocalName($root, 'metadata');
        $title = $this->text($metadata, 'title');
        $description = $this->text($metadata, 'description');
        $severity = $this->text($metadata, 'severity');
        $cvssScore = null;
        $cves = [];
        $references = [];

        if ($metadata !== null) {
            foreach ($this->descendantsByLocalName($metadata, 'reference') as $reference) {
                $refId = trim($reference->getAttribute('ref_id'));
                $source = trim($reference->getAttribute('source'));
                if ($refId === '') {
                    continue;
                }
                $references[] = [
                    'id' => $refId,
                    'source' => $source,
                    'url' => trim($reference->getAttribute('ref_url')) ?: null,
                ];
                if (strcasecmp($source, 'CVE') === 0) {
                    $cves[] = strtoupper($refId);
                }
            }

            foreach ($this->descendantsByLocalName($metadata, 'cve') as $cve) {
                $id = strtoupper(trim($cve->textContent));
                if ($id !== '') {
                    $cves[] = $id;
                }
                $vector = trim($cve->getAttribute('cvss3'));
                if ($cvssScore === null && $vector !== '') {
                    $cvssScore = Cvss3Calculator::score($vector);
                }
                if ($severity === '') {
                    $severity = trim($cve->getAttribute('impact'));
                }
            }
        }

        $advisoryId = null;
        if (preg_match('/^(CLSA-\d{4}:\d+)/i', $title, $matches) === 1) {
            $advisoryId = strtoupper($matches[1]);
        }
        if ($advisoryId === null) {
            foreach ($references as $reference) {
                if (strcasecmp($reference['source'], 'CLSA') === 0 && $reference['id'] !== '') {
                    $advisoryId = strtoupper($reference['id']);
                    break;
                }
            }
        }
        if ($advisoryId === null) {
            $advisoryId = strtoupper($root->getAttribute('id'));
        }

        $criteriaRoot = null;
        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'criteria') {
                $criteriaRoot = $child;
                break;
            }
        }

        return [
            'definition_id' => $root->getAttribute('id'),
            'advisory_id' => $advisoryId,
            'title' => $title,
            'description' => $description,
            'severity' => $this->normalizeSeverity($severity),
            'cvss_score' => $cvssScore,
            'cve_ids' => array_values(array_unique($cves)),
            'references' => $references,
            'criteria' => $criteriaRoot === null ? null : $this->rawCriteria($criteriaRoot),
        ];
    }

    /** @return array<string,mixed> */
    private function rawCriteria(DOMElement $criteria): array
    {
        $children = [];
        foreach ($criteria->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }
            if ($child->localName === 'criterion') {
                $children[] = [
                    'type' => 'criterion',
                    'test_ref' => $child->getAttribute('test_ref'),
                    'comment' => $child->getAttribute('comment'),
                    'negate' => strtolower($child->getAttribute('negate')) === 'true',
                ];
            } elseif ($child->localName === 'criteria') {
                $children[] = [
                    'type' => 'criteria',
                    'criteria' => $this->rawCriteria($child),
                ];
            } else {
                $children[] = [
                    'type' => 'unsupported',
                    'element' => $child->localName,
                ];
            }
        }

        return [
            'operator' => strtoupper($criteria->getAttribute('operator') ?: 'OR'),
            'negate' => strtolower($criteria->getAttribute('negate')) === 'true',
            'children' => $children,
        ];
    }

    /**
     * @param  array<string,mixed>  $tests
     * @param  array<string,mixed>  $objects
     * @param  array<string,mixed>  $states
     * @param  list<string>  $unsupportedKinds
     * @return array{operator:string,children:list<array<string,mixed>>}
     */
    private function resolveCriteria(
        array $criteria,
        array $tests,
        array $objects,
        array $states,
        array &$unsupportedKinds,
    ): array {
        $children = [];

        foreach ($criteria['children'] as $child) {
            if ($child['type'] === 'criteria') {
                $children[] = $this->resolveCriteria(
                    $child['criteria'],
                    $tests,
                    $objects,
                    $states,
                    $unsupportedKinds,
                );
                continue;
            }

            if ($child['type'] === 'unsupported') {
                $unsupportedKinds[] = 'unsupported_criteria';
                $children[] = [
                    'type' => 'unsupported',
                    'element' => $child['element'] ?? '',
                    'supported' => false,
                ];
                continue;
            }

            $ref = $child['test_ref'];
            $testRow = $tests[$ref] ?? null;
            $kind = $testRow['kind'] ?? 'missing_reference';

            if ($testRow === null) {
                $unsupportedKinds[] = 'missing_reference';
                $children[] = [
                    'type' => 'criterion',
                    'test_ref' => $ref,
                    'comment' => $child['comment'],
                    'negate' => (bool) ($child['negate'] ?? false),
                    'test' => [
                        'id' => $ref,
                        'kind' => $kind,
                        'supported' => false,
                    ],
                ];
                continue;
            }

            if (! in_array($kind, self::SUPPORTED_TESTS, true)) {
                $unsupportedKinds[] = 'unsupported_test';
                $children[] = [
                    'type' => 'criterion',
                    'test_ref' => $ref,
                    'comment' => $child['comment'],
                    'negate' => (bool) ($child['negate'] ?? false),
                    'test' => [
                        'id' => $ref,
                        'kind' => $kind,
                        'supported' => false,
                    ],
                ];
                continue;
            }

            $object = $testRow['object_ref'] !== null
                ? ($objects[$testRow['object_ref']] ?? null)
                : null;
            if ($object === null) {
                $unsupportedKinds[] = $testRow['object_ref'] === null ? 'missing_reference' : 'missing_object';
                $children[] = [
                    'type' => 'criterion',
                    'test_ref' => $ref,
                    'comment' => $child['comment'],
                    'negate' => (bool) ($child['negate'] ?? false),
                    'test' => [
                        'id' => $ref,
                        'kind' => $kind,
                        'supported' => false,
                    ],
                ];
                continue;
            }

            $state = null;
            if ($testRow['state_ref'] !== null) {
                $state = $states[$testRow['state_ref']] ?? null;
                if ($state === null) {
                    $unsupportedKinds[] = 'missing_reference';
                    $children[] = [
                        'type' => 'criterion',
                        'test_ref' => $ref,
                        'comment' => $child['comment'],
                        'negate' => (bool) ($child['negate'] ?? false),
                        'test' => [
                            'id' => $ref,
                            'kind' => $kind,
                            'supported' => false,
                        ],
                    ];
                    continue;
                }
            }

            $state = $state ?? [];
            $stateSupported = $this->stateIsSupported($kind, $state);
            if (! $stateSupported) {
                $unsupportedKinds[] = 'unsupported_state';
            }

            $children[] = [
                'type' => 'criterion',
                'test_ref' => $ref,
                'comment' => $child['comment'],
                'negate' => (bool) ($child['negate'] ?? false),
                'test' => [
                    'id' => $ref,
                    'kind' => $kind,
                    'check' => $testRow['check'],
                    'comment' => $testRow['comment'],
                    'supported' => $stateSupported,
                    'object' => $object,
                    'state' => $state,
                ],
            ];
        }

        return [
            'operator' => $criteria['operator'],
            'negate' => (bool) ($criteria['negate'] ?? false),
            'children' => $children,
        ];
    }

    /**
     * @param  array<string, array{operation:string,datatype:string,value:string}>  $state
     */
    private function stateIsSupported(string $kind, array $state): bool
    {
        $fields = match ($kind) {
            'rpminfo_test' => ['evr', 'arch', 'name', 'version', 'release', 'epoch', 'signature_keyid'],
            'rpmverifyfile_test' => ['name', 'version', 'release', 'epoch', 'arch'],
            default => [],
        };
        $operations = [
            'equals',
            'not equal',
            'less than',
            'less than or equal',
            'greater than',
            'greater than or equal',
            'pattern match',
            'case insensitive equals',
        ];

        foreach ($state as $field => $condition) {
            if (! in_array($field, $fields, true)) {
                return false;
            }
            $operation = strtolower(trim((string) ($condition['operation'] ?? 'equals')));
            if (! in_array($operation, $operations, true)) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string,mixed> */
    private function parseTest(DOMElement $root, string $kind): array
    {
        $objectRef = null;
        $stateRef = null;
        foreach ($root->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }
            if ($child->localName === 'object' && $child->getAttribute('object_ref') !== '') {
                $objectRef = $child->getAttribute('object_ref');
            } elseif ($child->localName === 'state' && $child->getAttribute('state_ref') !== '') {
                $stateRef = $child->getAttribute('state_ref');
            }
        }

        return [
            'id' => $root->getAttribute('id'),
            'kind' => $kind,
            'check' => $root->getAttribute('check') ?: 'at least one',
            'comment' => $root->getAttribute('comment'),
            'object_ref' => $objectRef,
            'state_ref' => $stateRef,
        ];
    }

    /** @return array<string,mixed> */
    private function parseObject(DOMElement $root, string $kind): array
    {
        $object = ['kind' => $kind, 'id' => $root->getAttribute('id')];
        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $object[$child->localName] = trim($child->textContent);
            }
        }
        if (! isset($object['name'])) {
            $name = $this->text($root, 'name');
            if ($name !== '') {
                $object['name'] = $name;
            }
        }

        return $object;
    }

    /** @return array<string,array{operation:string,datatype:string,value:string}> */
    private function parseState(DOMElement $root, string $kind): array
    {
        $state = [];
        foreach ($root->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }
            $state[$child->localName] = [
                'operation' => $child->getAttribute('operation') ?: 'equals',
                'datatype' => $child->getAttribute('datatype') ?: 'string',
                'value' => trim($child->textContent),
            ];
        }

        return $state;
    }

    private function normalizeSeverity(string $severity): string
    {
        return match (strtolower(trim($severity))) {
            'critical' => 'critical',
            'important', 'high' => 'high',
            'moderate', 'medium' => 'medium',
            'low', 'negligible' => 'low',
            default => 'unknown',
        };
    }

    private function text(?DOMElement $root, string $name): string
    {
        if ($root === null) {
            return '';
        }
        $node = $this->firstByLocalName($root, $name);

        return $node === null ? '' : trim($node->textContent);
    }

    private function firstByLocalName(DOMNode $root, string $name): ?DOMElement
    {
        foreach ($root->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }
            if ($child->localName === $name) {
                return $child;
            }
            $found = $this->firstByLocalName($child, $name);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /** @return list<DOMElement> */
    private function descendantsByLocalName(DOMNode $root, string $name): array
    {
        $found = [];
        foreach ($root->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }
            if ($child->localName === $name) {
                $found[] = $child;
            }
            array_push($found, ...$this->descendantsByLocalName($child, $name));
        }

        return $found;
    }
}
