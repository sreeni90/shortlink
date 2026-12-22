<?php

namespace App\Actions\Links;

use App\Models\BulkImport;
use App\Models\ShortLink;
use App\Models\User;
use App\Models\Workspace;
use App\ShortLinks\Alias;
use App\ShortLinks\BulkCsv;
use App\ShortLinks\Destination;
use App\Support\ActivityLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Creates links from parsed CSV rows. Each row is checked on its own and
 * goes through CreateShortLink, so the same alias, address and domain rules
 * apply as in the form. A refused row never stops the others.
 *
 * Each row gets a creation key derived from the upload's key and its line,
 * so sending the same upload twice creates nothing new.
 */
class ImportShortLinks
{
    public function __construct(private CreateShortLink $create) {}

    /**
     * Checks rows without creating anything.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{line: int, destination: string, alias: string, result: string, message: string, url?: string}>
     */
    public function check(Workspace $workspace, array $rows): array
    {
        $seen = [];
        $out = [];

        foreach ($rows as $row) {
            [$problem] = $this->prepare($workspace, $row);
            if ($problem === null && $row['alias'] !== '') {
                $alias = Alias::normalize($row['alias']);
                if (isset($seen[$alias])) {
                    $problem = 'The alias is used twice in this file (line '.$seen[$alias].').';
                } elseif (ShortLink::withTrashed()->where('alias', $alias)->exists()) {
                    $problem = 'This alias is already taken.';
                }
                $seen[$alias] ??= $row['line'];
            }

            $out[] = $this->result($row, $problem === null ? 'ready' : 'error', $problem ?? 'Ready to create.');
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function handle(User $actor, Workspace $workspace, string $importKey, string $filename, array $rows): BulkImport
    {
        $existing = $workspace->bulkImports()->where('import_key', $importKey)->first();
        if ($existing) {
            return $existing;
        }

        $results = [];
        $created = 0;

        foreach ($rows as $row) {
            [$problem, $data] = $this->prepare($workspace, $row);
            if ($problem !== null) {
                $results[] = $this->result($row, 'error', $problem);

                continue;
            }

            try {
                $link = $this->create->handle($actor, $workspace, $data + [
                    'creation_key' => self::rowKey($importKey, (int) $row['line']),
                ]);
                $link->loadMissing('domain');
                $results[] = $this->result($row, 'created', 'Created.', $link->publicUrl(), $link->alias);
                $created++;
            } catch (ValidationException $e) {
                $results[] = $this->result($row, 'error', collect($e->errors())->flatten()->first() ?? 'The link could not be created.');
            }
        }

        try {
            $import = $workspace->bulkImports()->create([
                'user_id' => $actor->getKey(),
                'import_key' => $importKey,
                'filename' => mb_strimwidth($filename, 0, 190, ''),
                'total_rows' => count($results),
                'created_count' => $created,
                'failed_count' => count($results) - $created,
                'results' => $results,
            ]);
        } catch (UniqueConstraintViolationException) {
            // The same upload sent twice at once: its rows replayed above, keep the first record.
            return $workspace->bulkImports()->where('import_key', $importKey)->firstOrFail();
        }

        ActivityLogger::record($workspace, $actor, 'links.imported', $import, ['name' => $import->filename, 'size' => $created]);

        return $import;
    }

    /** A stable UUID-shaped key for one line of one upload. */
    public static function rowKey(string $importKey, int $line): string
    {
        $hex = hash('sha256', strtolower($importKey).'|'.$line);

        return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-'.substr($hex, 12, 4).'-'.substr($hex, 16, 4).'-'.substr($hex, 20, 12);
    }

    /**
     * @return array{0: ?string, 1: array<string, mixed>}
     */
    private function prepare(Workspace $workspace, array $row): array
    {
        if ($row['extra'] ?? false) {
            return ['The row has more cells than the header.', []];
        }

        $destination = (string) $row['destination'];
        if ($problem = Destination::problem($destination)) {
            return [$problem, []];
        }

        $alias = Alias::normalize($row['alias']);
        if ($alias !== '' && ! Alias::isValid($alias)) {
            return ['Use 4–40 lowercase letters, digits and dashes for the alias, or leave it empty.', []];
        }

        $expiresAt = null;
        if ($row['expires_at'] !== '') {
            $timezone = $workspace->timezone ?: 'UTC';
            try {
                $parsed = Carbon::createFromFormat('!'.BulkCsv::EXPIRY_FORMAT, $row['expires_at'], $timezone);
            } catch (\Throwable) {
                $parsed = false;
            }
            if (! $parsed || $parsed->format(BulkCsv::EXPIRY_FORMAT) !== $row['expires_at']) {
                return ['Write expires_at as YYYY-MM-DD HH:MM in '.$timezone.' time, for example 2027-03-31 18:00.', []];
            }
            $expiresAt = $parsed->utc();
            if ($expiresAt->lessThanOrEqualTo(now())) {
                return ['The expiry is in the past.', []];
            }
        }

        $domain = null;
        if ($row['domain'] !== '') {
            $domain = $workspace->linkDomains()->where('verified_hostname', strtolower($row['domain']))->whereNull('suspended_at')->first();
            if (! $domain) {
                return ['The domain is not a verified domain of this workspace.', []];
            }
        }

        return [null, ['destination' => $destination, 'alias' => $alias, 'expires_at' => $expiresAt, 'domain' => $domain]];
    }

    private function result(array $row, string $result, string $message, string $url = '', ?string $alias = null): array
    {
        return [
            'line' => (int) $row['line'],
            'destination' => mb_strimwidth((string) $row['destination'], 0, Destination::MAX_LENGTH, ''),
            'alias' => $alias ?? Alias::normalize($row['alias']),
            'url' => $url,
            'result' => $result,
            'message' => $message,
        ];
    }
}
