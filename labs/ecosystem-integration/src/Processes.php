<?php

declare(strict_types=1);

namespace EcosystemLab;

/** Runs the same work in several processes, as the workers of an application do, and gathers what each returns. */
final readonly class Processes
{
    /**
     * @param \Closure(int): mixed $work returns something JSON can hold; it opens its own connections
     *
     * @return list<mixed> one result per process
     */
    public static function run(int $count, \Closure $work): array
    {
        $files = [];
        $children = [];

        for ($number = 0; $number < $count; ++$number) {
            $files[$number] = (string) tempnam(sys_get_temp_dir(), 'lab');
            $child = pcntl_fork();

            if ($child === 0) {
                try {
                    $answer = ['result' => $work($number)];
                } catch (\Throwable $failure) {
                    $answer = ['failure' => $failure::class . ': ' . $failure->getMessage()];
                }
                file_put_contents($files[$number], json_encode($answer));
                // No destructor or shutdown function of the parent runs in the child.
                posix_kill(posix_getpid(), \SIGKILL);
            }
            $children[] = $child;
        }
        $results = [];

        foreach ($children as $number => $child) {
            pcntl_waitpid($child, $status);
            $answer = json_decode((string) file_get_contents($files[$number]), true);
            unlink($files[$number]);

            if (!is_array($answer) || isset($answer['failure'])) {
                throw new \RuntimeException('Process ' . $number . ': ' . ($answer['failure'] ?? 'no answer'));
            }
            $results[] = $answer['result'];
        }

        return $results;
    }
}
