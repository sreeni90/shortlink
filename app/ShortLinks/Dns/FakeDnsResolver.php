<?php

namespace App\ShortLinks\Dns;

/** For tests and local demos: answers from a list instead of the network. */
class FakeDnsResolver implements DnsResolver
{
    /** @var array<string, list<string>|null> */
    public array $records = [];

    /** @var list<string> */
    public array $asked = [];

    public function set(string $name, ?array $values): self
    {
        $this->records[strtolower($name)] = $values;

        return $this;
    }

    public function txt(string $name): ?array
    {
        $this->asked[] = $name;

        return array_key_exists(strtolower($name), $this->records) ? $this->records[strtolower($name)] : [];
    }
}
