<?php

namespace App\Console\Commands;

use App\Models\QuizAttempt;
use Illuminate\Console\Command;

/**
 * An exam attempt whose time ran out while the student was away (page closed, phone locked)
 * used to stay "In Progress" until she came back, and was then marked 0%. This closes it on time
 * and marks the answers the page saved as she went.
 */
class CloseExpiredQuizAttempts extends Command
{
    protected $signature = 'quiz-attempts:close-expired';

    protected $description = 'Mark timed quiz attempts left open past their time limit, using the answers saved so far';

    public function handle(): int
    {
        $closed = 0;
        QuizAttempt::with('quiz')
            ->where('status', 'In Progress')
            ->whereHas('quiz', fn ($q) => $q->whereNotNull('time_limit_minutes')->where('time_limit_minutes', '>', 0))
            ->chunkById(100, function ($attempts) use (&$closed) {
                foreach ($attempts as $attempt) {
                    // 5 minutes past the limit, the same grace a late send gets.
                    if ($attempt->started_at->diffInSeconds(now()) <= ($attempt->quiz->time_limit_minutes * 60) + 300) {
                        continue;
                    }
                    if ($attempt->finish($attempt->answersToMark([]), $attempt->quiz->time_limit_minutes)) {
                        $closed++;
                    }
                }
            });

        $this->info("Closed {$closed} expired attempt(s).");

        return self::SUCCESS;
    }
}
