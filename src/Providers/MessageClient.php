<?php

namespace WinLocal\MessageBus\Providers;

use Aws\Sns\SnsClient;
use WinLocal\MessageBus\Contracts\MessageClientInterface;
use WinLocal\MessageBus\Contracts\SubjectEnum;

class MessageClient implements MessageClientInterface
{
    protected SnsClient $sns;

    public function __construct(
        protected array $config
    ) {
        $this->sns = new SnsClient($this->config);
    }

    public function publish(SubjectEnum $subject, array $message, ?string $topicArn = null): void
    {
        $topic = $topicArn ?? ($this->config['topic'] ?? null);

        if (! is_string($topic) || $topic === '') {
            throw new \InvalidArgumentException('SNS topic ARN is not configured.');
        }

        $this->sns->publish([
            'TopicArn' => $topic,
            'Message' => json_encode($message),
            'Subject' => $subject->value,
        ]);
    }

    public function getSnsClient(): SnsClient
    {
        return $this->sns;
    }
}
