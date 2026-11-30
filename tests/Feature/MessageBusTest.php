<?php

namespace WinLocal\MessageBus\Tests\Feature;

use Aws\History;
use Aws\Middleware;
use Aws\MockHandler;
use Aws\Result;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Finder\SplFileInfo;
use WinLocal\MessageBus\Contracts\ExecutorResolverInterface;
use WinLocal\MessageBus\Contracts\MessageClientInterface;
use WinLocal\MessageBus\Enums\AccountsSubject;
use WinLocal\MessageBus\Enums\AWSSubject;
use WinLocal\MessageBus\Enums\SharetagSubject;
use WinLocal\MessageBus\Enums\WinlocalSubject;
use WinLocal\MessageBus\Exceptions\ExecutorValidatorException;
use WinLocal\MessageBus\Exceptions\SqsJobInterfaceNotImplementedException;
use WinLocal\MessageBus\Jobs\SnsSendJob;
use WinLocal\MessageBus\Jobs\SqsGetJob;
use WinLocal\MessageBus\Providers\ExecutorResolver;
use WinLocal\MessageBus\Tests\Data\Handlers\RekognitionFaceDetection;
use WinLocal\MessageBus\Tests\TestCase;

class MessageBusTest extends TestCase
{
    public function testAdvertCreateHandlerSuccess()
    {
        $this->setUpHandlerResolver();
        $history = $this->mockAws(4);
        $userId = Uuid::uuid4()->toString();
        $workspaceId = Uuid::uuid4()->toString();
        SqsGetJob::dispatch(
            WinlocalSubject::AdvertCreated->value,
            [
                'context_id' => $userId,
                'context' => ['type' => 'Advert'],
                'user_id' => $userId,
                'workspace_id' => $workspaceId,
                'data' => [
                    'user_id' => $userId,
                    'workspace_id' => $workspaceId,
                ],
            ]
        );

        $data = $history->getLastCommand()->toArray();
        $message = json_decode($data['Message']);
        $this->assertEquals(WinlocalSubject::AdvertCreated->value, $data['Subject']);
        $this->assertEquals($message->data->workspace_id, $workspaceId);
    }

    public function testAudienceCreateHandlerSuccess()
    {
        $this->setUpHandlerResolver();
        $history = $this->mockAws(4);
        $userId = Uuid::uuid4()->toString();
        $workspaceId = Uuid::uuid4()->toString();
        SqsGetJob::dispatch(
            WinlocalSubject::AudienceCreated->value,
            [
                'context_id' => $userId,
                'context' => ['type' => 'Advert'],
                'user_id' => $userId,
                'workspace_id' => $workspaceId,
                'data' => [
                    'user_id' => $userId,
                    'workspace_id' => $workspaceId,
                ],
            ]
        );

        $data = $history->getLastCommand()->toArray();
        $message = json_decode($data['Message']);
        $this->assertEquals(WinlocalSubject::AudienceCreated->value, $data['Subject']);
        $this->assertEquals($message->data->workspace_id, $workspaceId);
    }

    public function testAdvertCreateValidationError()
    {
        $this->expectException(ExecutorValidatorException::class);
        $this->setUpHandlerResolver();
        $userId = Uuid::uuid4()->toString();
        $workspaceId = Uuid::uuid4()->toString();
        SqsGetJob::dispatch(
            WinlocalSubject::AdvertCreated->value,
            [
                'context_id' => $userId,
                'context' => ['type' => 'Advert'],
                'user_id' => $userId,
                'workspace_id' => $workspaceId,
                'data' => [
                ],
            ]
        );
    }

    public function testJobTagBeforeColonRoutesToHandler(): void
    {
        config(['messagebus.subject_enum' => [
            WinlocalSubject::class,
            SharetagSubject::class,
            AWSSubject::class,
        ]]);
        $this->setUpHandlerResolver();
        RekognitionFaceDetection::$handledSubject = null;
        RekognitionFaceDetection::$handledPayload = null;

        $payload = [
            'API' => 'StartFaceDetection',
            'JobTag' => 'lambda.rekognition.face-detection:42',
            'Status' => 'SUCCEEDED',
        ];

        SqsGetJob::dispatch('', $payload);

        $this->assertSame(AWSSubject::LambdaRekognitionFaceDetection, RekognitionFaceDetection::$handledSubject);
        $this->assertSame($payload, RekognitionFaceDetection::$handledPayload);
    }

    public function testPublishTargetsTheGivenTopic(): void
    {
        config(['queue.connections.sqs-sns.topic' => 'arn:aws:sns:us-east-2:1:default']);
        $history = $this->mockAws(1);

        $job = new SnsSendJob(
            AccountsSubject::UserUpdated,
            ['subject_id' => '15'],
            'arn:aws:sns:us-east-2:1:identity-events',
        );
        $job->handle(resolve(MessageClientInterface::class));

        $data = $history->getLastCommand()->toArray();
        $this->assertSame('arn:aws:sns:us-east-2:1:identity-events', $data['TopicArn']);
        $this->assertSame(AccountsSubject::UserUpdated->value, $data['Subject']);
        $this->assertSame('15', json_decode($data['Message'])->subject_id);
    }

    public function testPublishWithoutATopicFails(): void
    {
        config(['queue.connections.sqs-sns.topic' => null]);
        $this->mockAws(1);

        $this->expectException(\InvalidArgumentException::class);

        resolve(MessageClientInterface::class)->publish(AccountsSubject::UserDeleted, ['subject_id' => '1']);
    }

    public function testInterfaceNotImplementedError()
    {
        $this->expectException(SqsJobInterfaceNotImplementedException::class);
        $this->setUpHandlerResolver();
        $userId = Uuid::uuid4()->toString();
        $workspaceId = Uuid::uuid4()->toString();
        SqsGetJob::dispatch(
            WinlocalSubject::AudienceDeleted->value,
            [
                'context_id' => $userId,
                'context' => ['type' => 'Advert'],
                'user_id' => $userId,
                'workspace_id' => $workspaceId,
                'data' => [
                ],
            ]
        );
    }

    protected function setUpHandlerResolver(): void
    {
        $resolveMock = new class() extends ExecutorResolver
        {
            protected function getAllFiles(string $path): array
            {
                return File::allFiles(__DIR__.'/../'.$path);
            }

            protected function createClassName(SplFileInfo $file): string
            {
                $path = str_replace('/', '\\', Str::after($file->getPath(), '../'));

                return 'WinLocal\\MessageBus\\Tests\\'.$path.'\\'.$file->getFilenameWithoutExtension();
            }
        };

        $this->instance(ExecutorResolverInterface::class, $resolveMock);
    }

    protected function mockAws(int $times = 1): History
    {
        $messageClient = resolve(MessageClientInterface::class);
        $handlerList = $messageClient->getSnsClient()->getHandlerList();

        $mock = new MockHandler();
        while ($times-- > 0) {
            $mock->append(new Result(['message' => 'success']));
        }
        $handlerList->setHandler($mock);

        $history = new History();
        $handlerList->appendSign(Middleware::history($history));

        $this->instance(MessageClientInterface::class, $messageClient);

        return $history;
    }
}
