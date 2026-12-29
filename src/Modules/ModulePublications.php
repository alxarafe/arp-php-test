<?php

declare(strict_types=1);

namespace ArpPhpTest\Modules;

use Alxarafe\Arp\Dictionary\Cds\ReadCatalog;
use Alxarafe\Arp\Dictionary\Configuration\ConfigurationFailure;
use Alxarafe\Arp\Dictionary\Configuration\Publications;
use DomainException;

/** Adapts application manifest registrations to the public ARP publication API. */
final class ModulePublications
{
    /**
     * @param array<string, array{projection: string, fields: list<string>, operations: list<string>, ...}> $targets
     */
    public static function validate(ReadCatalog $catalog, array $targets, string $kind): void
    {
        $snapshot = $catalog->resolve();
        if (!$snapshot->valid) {
            return;
        }
        $views = ((array) $snapshot->projection())['projections'] ?? null;
        if (!is_array($views)) {
            throw new DomainException('CDS projection is invalid');
        }
        foreach ($targets as $id => $target) {
            $document = (object) [
                'apiVersion' => 'arp.publications/v1',
                'publications' => (object) [
                    $id => (object) [
                        'projection' => $target['projection'],
                        'operations' => $target['operations'],
                    ],
                ],
            ];
            try {
                Publications::resolve($document, $views, [$id => $target['fields']]);
            } catch (ConfigurationFailure $failure) {
                $message = match ($failure->reason) {
                    'PROJECTION_UNRESOLVED' => 'references an unknown projection',
                    'PUBLICATION_FIELDS_MISMATCH' => 'fields do not match its projection',
                    'OPERATION_EXPANSION' => 'operation is not exposed by its projection',
                    default => 'publication is invalid',
                };
                throw new DomainException("{$kind} target '{$id}' {$message}", 0, $failure);
            }
        }
    }
}
