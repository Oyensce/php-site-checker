<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Analysis;

use Oyensce\SiteChecker\Check\CheckResult;
use Oyensce\SiteChecker\Config\Config;

final class PromptBuilder
{
    public const MAX_URLS = 20;

    public function __construct(private readonly Redactor $redactor = new Redactor()) {}

    /**
     * Build the request payload, or null when no URL needs analysis.
     *
     * @param list<CheckResult> $results
     *
     * @return array{model: string, messages: list<array{role: string, content: string}>}|null
     */
    public function build(array $results, Config $config): ?array
    {
        $rows = [];
        foreach ($results as $result) {
            $isSslExpiring = $result->sslDaysRemaining !== null
                && $result->sslDaysRemaining <= $config->sslWarnDays;
            if ($result->isSuccess() && !$result->isSlow && !$isSslExpiring) {
                continue;
            }
            $rows[] = [
                'url' => $this->redactor->sanitizeUrl($result->url),
                'status' => $result->statusCode,
                'response_time_ms' => $result->responseTimeMs,
                'error_type' => $this->redactor->errorType($result->error, $result->statusCode),
                'ssl_days_left' => $result->sslDaysRemaining,
            ];
            if (count($rows) >= self::MAX_URLS) {
                break;
            }
        }
        if ($rows === []) {
            return null;
        }

        $languageName = $config->aiLanguage === 'id' ? 'Indonesian' : 'English';
        $rowsJson = json_encode($rows, JSON_UNESCAPED_SLASHES);
        $userContent = 'For each URL below, give the likely cause and short checks to run. '
            . "Answer in {$languageName}. Keep it brief, one short block per URL.\n"
            . ($rowsJson === false ? '[]' : $rowsJson);

        return [
            'model' => $config->aiModel ?? '',
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'You explain website check failures. You only get status data, '
                        . 'never page content. Say when the cause is uncertain.',
                ],
                ['role' => 'user', 'content' => $userContent],
            ],
        ];
    }
}
