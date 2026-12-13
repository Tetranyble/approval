<?php

namespace Tetranyble\Approval\Domain\Assignment;

class DirectorySnapshot
{
    /** @var array<string, Person> */
    private array $peopleById;

    /** @param list<Person> $people */
    public function __construct(
        public string $workspaceId,
        array $people
    ) {
        if (trim($workspaceId) === '') {
            throw new \InvalidArgumentException(
                'Workspace ID is required'
            );
        }

        $byId = [];

        foreach ($people as $person) {
            if (
                ! $person instanceof Person ||
                $person->workspaceId !== $workspaceId
            ) {
                throw new \InvalidArgumentException(
                    'Directory contains a foreign-workspace '
                    .'or invalid person'
                );
            }

            if (isset($byId[$person->id])) {
                throw new \InvalidArgumentException(
                    'Duplicate person in directory'
                );
            }

            $byId[$person->id] = $person;
        }

        $this->peopleById = $byId;
    }

    public function find(string $id): ?Person
    {
        return $this->peopleById[$id] ?? null;
    }

    /** @return list<Person> */
    public function people(): array
    {
        return array_values($this->peopleById);
    }
}
