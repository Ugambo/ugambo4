<?php

namespace App\Enums;

/** The kind of assessment raised. */
enum AssessmentKind: string
{
    case SelfAssessment = 'self';
    case BestOfJudgement = 'boj';
    case Government = 'government';
    case Additional = 'additional';
    case Levy = 'levy';

    public function label(): string
    {
        return match ($this) {
            self::SelfAssessment => 'Self-assessment (taxpayer\'s return)',
            self::BestOfJudgement => 'Best of judgement (no return filed)',
            self::Government => 'Government assessment',
            self::Additional => 'Additional assessment (after audit)',
            self::Levy => 'Levy or fee',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
