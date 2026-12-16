<?php

declare(strict_types=1);

namespace Dbots\Tests\Unit\Module\Sumidero;

use Dbots\Irc\Adapter\In\IrcMessage;
use Dbots\Irc\Application\NetworkState;
use Dbots\Module\ModuleContext;
use Dbots\Tests\Support\RecordingEnforcement;
use Dbots\Tests\Support\RecordingTransport;
use Modules\Sumidero\SumideroModule;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Exercises the module's own dispatch, which the service tests never reach. */
final class SumideroModuleDispatchTest extends TestCase
{
    private RecordingEnforcement $enforcement;
    private SumideroModule $module;
    private ModuleContext $context;
    private NetworkState $state;
    private int $counter = 0;

    protected function setUp(): void
    {
        $_ENV['DBOTS_SUMIDERO_GATE_ENABLED'] = 'no';
        $_ENV['DBOTS_SUMIDERO_WATCHED'] = '#SitioChat';
        $_ENV['DBOTS_SUMIDERO_FLOOD_ENABLED'] = 'yes';
        $_ENV['DBOTS_SUMIDERO_FLOOD_MESSAGES'] = '6';
        $_ENV['DBOTS_SUMIDERO_FLOOD_WINDOW'] = '60';

        $this->enforcement = new RecordingEnforcement();
        $this->context = new ModuleContext(
            '003A00100',
            '003',
            new RecordingTransport(),
            $this->enforcement,
            new PDO('sqlite::memory:'),
            static fn (): null => null,
        );
        $this->module = new SumideroModule();
        $this->module->onLoad($this->context);
        $this->state = new NetworkState();
        $this->state->introduceUser('001AAAAAA', 'Victim', null, '', 'victim.example.com', null);
        $this->state->introduceUser('001BBBBBB', 'Kicker', null, '', 'kicker.example.com', null);
    }

    #[Test]
    public function aKickForgetsTheVictimNotTheKicker(): void
    {
        $this->say('001AAAAAA', 5);
        $this->handle(new IrcMessage('001BBBBBB', 'KICK', ['#SitioChat', '001AAAAAA'], 'bye'));
        $this->say('001AAAAAA', 5);

        self::assertCount(0, $this->enforcement->shuns);
    }

    #[Test]
    public function aQuitForgetsTheLeavingUser(): void
    {
        $this->say('001AAAAAA', 5);
        $this->handle(new IrcMessage('001AAAAAA', 'QUIT', [], 'bye'));
        $this->say('001AAAAAA', 5);

        self::assertCount(0, $this->enforcement->shuns);
    }

    private function say(string $uid, int $times): void
    {
        for ($i = 0; $i < $times; ++$i) {
            $this->handle(new IrcMessage($uid, 'PRIVMSG', ['#SitioChat'], 'hola '.$this->counter++));
        }
    }

    private function handle(IrcMessage $message): void
    {
        $this->module->handle($message, $this->state, $this->context);
    }
}
