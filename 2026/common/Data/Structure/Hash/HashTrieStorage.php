<?php

declare(strict_types=1);
namespace Grk\Data\Structure\Hash;

class HashTrieStorage
{
    /** @var array<string, array<string, array<string, array<string, bool>>>> */
    private array $storage = [];

    /**
     * Hashes the input string with MD5 and stores it across a 4-level nested array.
     */
    public function add(string $value): void
    {
        [$l1, $l2, $l3, $l4] = $this->splitHash(md5($value));

        $this->storage[$l1][$l2][$l3][$l4] = true;
    }

    /**
     * Checks whether the MD5 hash of the given string exists in storage.
     */
    public function has(string $value): bool
    {
        [$l1, $l2, $l3, $l4] = $this->splitHash(md5($value));

        return isset($this->storage[$l1][$l2][$l3][$l4]);
    }

    /**
     * Removes the MD5 hash of the given string and prunes any empty parent branches.
     *
     * @return bool True if the entry existed and was removed, false otherwise.
     */
    public function remove(string $value): bool
    {
        [$l1, $l2, $l3, $l4] = $this->splitHash(md5($value));

        if (!isset($this->storage[$l1][$l2][$l3][$l4])) {
            return false;
        }

        // 1. Delete the leaf node
        unset($this->storage[$l1][$l2][$l3][$l4]);

        // 2. Prune empty parent levels bottom-up
        if ($this->storage[$l1][$l2][$l3] === []) {
            unset($this->storage[$l1][$l2][$l3]);

            if ($this->storage[$l1][$l2] === []) {
                unset($this->storage[$l1][$l2]);

                if ($this->storage[$l1] === []) {
                    unset($this->storage[$l1]);
                }
            }
        }

        return true;
    }

    /**
     * Optional helper to inspect the internal nested structure.
     *
     * @return array<string, array<string, array<string, array<string, bool>>>>
     */
    public function getStorage(): array
    {
        return $this->storage;
    }

    /**
     * Splits a 32-character MD5 string into chunks of 1, 2, 4, and 25 characters.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private function splitHash(string $hash): array
    {
        return [
            substr($hash, 0, 1),  // Level 1: 1 char  (offset 0)
            substr($hash, 1, 2),  // Level 2: 2 chars (offset 1)
            substr($hash, 3, 4),  // Level 3: 4 chars (offset 3)
            substr($hash, 7),     // Level 4: 25 chars (offset 7 to end)
        ];
    }
}