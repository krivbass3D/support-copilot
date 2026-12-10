<?php

namespace Krivbass3d\SupportCopilot\Console\Concerns;

use Krivbass3d\SupportCopilot\Privacy\CustomerData;

/**
 * Shared by the GDPR commands: validates the e-mail argument and collects
 * the shop user ids (found by e-mail plus any given with --user).
 */
trait ResolvesCustomer
{
    private function email(): ?string
    {
        $email = trim((string) $this->argument('email'));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->components->error('Please give a valid e-mail address.');

            return null;
        }

        return $email;
    }

    /**
     * @return list<int>
     */
    private function userIds(CustomerData $data, string $email): array
    {
        $given = array_map(intval(...), (array) $this->option('user'));

        return array_values(array_unique([...$data->userIdsFor($email), ...array_filter($given, fn (int $id) => $id > 0)]));
    }

    /**
     * @param  list<int>  $userIds
     * @param  array<string, int>  $counts
     */
    private function showCounts(array $userIds, array $counts): void
    {
        $this->components->twoColumnDetail('Shop user ids', $userIds === [] ? '—' : implode(', ', $userIds));

        foreach ($counts as $name => $count) {
            $this->components->twoColumnDetail(ucfirst($name), (string) $count);
        }
    }
}
