<?php

declare(strict_types=1);

namespace Dbots\Tests\Unit\NickServ;

use Dbots\ChanServ\Application\Port\Out\ChannelRepositoryInterface;
use Dbots\Domain\Account\Nick;
use Dbots\Domain\Channel\Channel;
use Dbots\Domain\Channel\ChannelName;
use Dbots\Domain\Channel\ChannelSetting;
use Dbots\Irc\Adapter\In\IrcMessage;
use Dbots\Irc\Application\AccountResolver;
use Dbots\Irc\Application\NetworkState;
use Dbots\NickServ\Adapter\In\Irc\NickServCommandHandler;
use Dbots\NickServ\Application\AccountInfo\AccountInfoHandler;
use Dbots\NickServ\Application\Blackmail\BlackmailHandler;
use Dbots\NickServ\Application\ChangePassword\ChangePasswordHandler;
use Dbots\NickServ\Application\DropNick\DropNickHandler;
use Dbots\NickServ\Application\Help\NickServHelp;
use Dbots\NickServ\Application\Identify\IdentifyHandler;
use Dbots\NickServ\Application\RegisterNick\RegisterNickHandler;
use Dbots\NickServ\Application\SendNewPassword\SendNewPasswordHandler;
use Dbots\NickServ\Application\SendPassword\SendPasswordHandler;
use Dbots\NickServ\Application\UpdateAccountSetting\UpdateAccountSettingHandler;
use Dbots\NickServ\Application\UpdateAutomode\UpdateAutomodeHandler;
use Dbots\NickServ\Application\ValidateRegistration\ValidateRegistrationHandler;
use Dbots\NickServ\Application\Vreg\VregHandler;
use Dbots\Tests\Support\InMemoryAccountRepository;
use Dbots\Tests\Support\InMemoryBlackmailRepository;
use Dbots\Tests\Support\InMemoryMemoRepository;
use Dbots\Tests\Support\InMemoryPendingRegistrationRepository;
use Dbots\Tests\Support\InMemoryUdbSettingsRepository;
use Dbots\Tests\Support\RecordingEmailSender;
use Dbots\Tests\Support\RecordingIrc;
use Dbots\Tests\Support\RecordingProjection;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class NickServCommandHandlerTest extends TestCase
{
    private RecordingIrc $irc;
    private RecordingProjection $projection;
    private InMemoryAccountRepository $accounts;
    private InMemoryBlackmailRepository $blackmail;
    private InMemoryPendingRegistrationRepository $pendings;
    private InMemoryUdbSettingsRepository $settings;
    private RecordingEmailSender $emailSender;
    private InMemoryMemoRepository $memos;
    private NickServCommandHandler $handler;
    private NetworkState $state;

    protected function setUp(): void
    {
        $accounts = new InMemoryAccountRepository();
        $this->accounts = $accounts;
        $this->blackmail = new InMemoryBlackmailRepository();
        $this->pendings = new InMemoryPendingRegistrationRepository();
        $this->settings = new InMemoryUdbSettingsRepository();
        $this->emailSender = new RecordingEmailSender();
        $this->memos = new InMemoryMemoRepository();
        $this->irc = new RecordingIrc();
        $this->projection = new RecordingProjection();
        $vreg = new VregHandler($this->settings);
        $confirmation = new \Dbots\NickServ\Application\RegistrationConfirmation\RegistrationConfirmationSender($this->emailSender, 'TestNet');
        $this->handler = new NickServCommandHandler(
            new RegisterNickHandler($accounts, new BlackmailHandler($this->blackmail), $vreg, $this->pendings, $this->emailSender, 'TestNet'),
            new IdentifyHandler($accounts),
            $this->irc,
            $this->projection,
            new ChangePasswordHandler($accounts),
            new DropNickHandler($accounts, new NoChannels()),
            new SendPasswordHandler($accounts, $this->memos),
            new SendNewPasswordHandler($accounts, $this->emailSender, 'noreply@example.com'),
            new UpdateAccountSettingHandler($accounts),
            new UpdateAutomodeHandler($accounts),
            new BlackmailHandler($this->blackmail),
            $vreg,
            new ValidateRegistrationHandler($this->pendings, $accounts, $confirmation),
            new AccountResolver($accounts),
            new AccountInfoHandler($accounts, new NoChannels(), $this->memos),
            $accounts,
            'NiCK',
            '003A00001',
            NickServHelp::create(),
        );
        $this->state = new NetworkState();
        $this->state->introduceUser('001AAAAAA', 'JuanJo');
    }

    #[Test]
    public function itRegistersAndLogsTheUserIn(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);

        self::assertSame(['001AAAAAA: Nickname registered. Identify with: /NICK JuanJo:<password>'], $this->irc->replies);
    }

    #[Test]
    public function itIdentifiesWithTheRightPassword(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('IDENTIFY hunter2'), $this->state);

        self::assertSame(['001AAAAAA: Password correct. Identify with: /NICK JuanJo:<password>'], $this->irc->replies);
    }

    #[Test]
    public function itBlocksIdentifyAfterTooManyWrongPasswords(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);

        for ($i = 0; $i < 5; ++$i) {
            $this->handler->handle($this->privmsg('identify wrong'.$i), $this->state);
        }

        $this->irc->replies = [];
        $this->handler->handle($this->privmsg('identify hunter2'), $this->state);

        self::assertSame(['001AAAAAA: Too many failed attempts. Try again in a few minutes.'], $this->irc->replies);
    }

    #[Test]
    public function itRejectsAWrongPassword(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('identify nope'), $this->state);

        self::assertSame(['001AAAAAA: Invalid password.'], $this->irc->replies);
    }

    #[Test]
    public function itNeverEchoesThePassword(): void
    {
        $this->handler->handle($this->privmsg('identify hunter2'), $this->state);

        foreach ($this->irc->replies as $reply) {
            self::assertStringNotContainsString('hunter2', $reply);
        }
    }

    #[Test]
    public function itIgnoresMessagesAddressedToAnotherTarget(): void
    {
        $message = new IrcMessage('001AAAAAA', 'PRIVMSG', ['ChanServ'], 'register hunter2');

        $this->handler->handle($message, $this->state);

        self::assertSame([], $this->irc->replies);
    }

    #[Test]
    public function itAnswersSyntaxErrors(): void
    {
        $this->handler->handle($this->privmsg('register'), $this->state);

        self::assertSame(['001AAAAAA: Syntax: REGISTER <password> [email]'], $this->irc->replies);
    }

    #[Test]
    public function itAnswersAnUnknownCommand(): void
    {
        $this->handler->handle($this->privmsg('banana'), $this->state);

        self::assertSame(['001AAAAAA: Unknown command. Use HELP to list the available commands.'], $this->irc->replies);
    }

    #[Test]
    public function itIgnoresUnknownSenders(): void
    {
        $message = new IrcMessage('001ZZZZZZ', 'PRIVMSG', ['NiCK'], 'register hunter2');

        $this->handler->handle($message, $this->state);

        self::assertSame([], $this->irc->replies);
    }

    #[Test]
    public function itChangesThePasswordWhenTheCurrentOneMatches(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->state->applyModeChange('001AAAAAA', '+r');
        $this->irc->replies = [];
        $this->projection->published = [];

        $this->handler->handle($this->privmsg('set password hunter2 nuevaclave'), $this->state);

        self::assertSame(['001AAAAAA: Your password has been changed.'], $this->irc->replies);
        self::assertSame(['JuanJo'], $this->projection->published);
        self::assertSame(IdentifyResultForTest::NewPasswordWorks, $this->identifyWith('nuevaclave'));
    }

    #[Test]
    public function itRejectsAWrongCurrentPassword(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->state->applyModeChange('001AAAAAA', '+r');
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('set password wrongpass nuevaclave'), $this->state);

        self::assertSame(['001AAAAAA: The current password is not correct.'], $this->irc->replies);
    }

    #[Test]
    public function itRequiresIdentificationToChangeThePassword(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('set password hunter2 nuevaclave'), $this->state);

        self::assertSame(['001AAAAAA: You must be identified to change your password.'], $this->irc->replies);
    }

    #[Test]
    public function itDropsTheAccountWithTheRightPassword(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->state->applyModeChange('001AAAAAA', '+r');
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('drop hunter2'), $this->state);

        self::assertSame(['001AAAAAA: Your account has been dropped.'], $this->irc->replies);
        self::assertSame(['JuanJo'], $this->projection()->removed);
    }

    #[Test]
    public function itRefusesToDropAnAccountThatStillOwnsChannels(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->state->applyModeChange('001AAAAAA', '+r');
        $this->irc->replies = [];

        $handler = $this->handlerWithChannels(new NoChannels('#test', 'JuanJo'));
        $handler->handle($this->privmsg('drop hunter2'), $this->state);

        self::assertSame(['001AAAAAA: Drop your registered channels first.'], $this->irc->replies);
    }

    private function identifyWith(string $password): IdentifyResultForTest
    {
        $result = (new IdentifyHandler($this->accounts))('JuanJo', $password);

        return IdentifyResultForTest::NewPasswordWorks === $this->map($result) ? IdentifyResultForTest::NewPasswordWorks : IdentifyResultForTest::Other;
    }

    private function map(\Dbots\NickServ\Application\Identify\IdentifyResult $result): IdentifyResultForTest
    {
        return \Dbots\NickServ\Application\Identify\IdentifyResult::Identified === $result
            ? IdentifyResultForTest::NewPasswordWorks
            : IdentifyResultForTest::Other;
    }

    private function projection(): RecordingProjection
    {
        return $this->projection;
    }

    private function handlerWithChannels(ChannelRepositoryInterface $channels): NickServCommandHandler
    {
        $vreg = new VregHandler($this->settings);
        $confirmation = new \Dbots\NickServ\Application\RegistrationConfirmation\RegistrationConfirmationSender($this->emailSender, 'TestNet');

        return new NickServCommandHandler(
            new RegisterNickHandler($this->accounts, new BlackmailHandler($this->blackmail), $vreg, $this->pendings, $this->emailSender, 'TestNet'),
            new IdentifyHandler($this->accounts),
            $this->irc,
            $this->projection,
            new ChangePasswordHandler($this->accounts),
            new DropNickHandler($this->accounts, $channels),
            new SendPasswordHandler($this->accounts, $this->memos),
            new SendNewPasswordHandler($this->accounts, $this->emailSender, 'noreply@example.com'),
            new UpdateAccountSettingHandler($this->accounts),
            new UpdateAutomodeHandler($this->accounts),
            new BlackmailHandler($this->blackmail),
            $vreg,
            new ValidateRegistrationHandler($this->pendings, $this->accounts, $confirmation),
            new AccountResolver($this->accounts),
            new AccountInfoHandler($this->accounts, $channels, $this->memos),
            $this->accounts,
            'NiCK',
            '003A00001',
            NickServHelp::create(),
        );
    }

    #[Test]
    public function anOperCanForbidAndUnforbid(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $oper = $this->operState();
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('FORBID JuanJo breaking rules', '001AAAAAA'), $oper);
        self::assertSame(['001AAAAAA: JuanJo is now forbidden.'], $this->irc->replies);
        self::assertTrue($this->accounts->findByNick(new Nick('JuanJo'))?->isForbidden());

        $this->irc->replies = [];
        $this->handler->handle($this->privmsg('UNFORBID JuanJo', '001AAAAAA'), $oper);
        self::assertFalse($this->accounts->findByNick(new Nick('JuanJo'))?->isForbidden());
    }

    #[Test]
    public function nonOpersCannotForbid(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('FORBID JuanJo nope'), $this->state);

        self::assertSame(['001AAAAAA: This command is restricted to IRC operators.'], $this->irc->replies);
        self::assertFalse($this->accounts->findByNick(new Nick('JuanJo'))?->isForbidden());
    }

    #[Test]
    public function anOperCanSuspendAndStatusReportsIt(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $oper = $this->operState();

        $this->handler->handle($this->privmsg('SUSPEND JuanJo abuse', '001AAAAAA'), $oper);
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('STATUS JuanJo'), $oper);

        self::assertNotEmpty($this->irc->replies);
        self::assertStringContainsString('suspended', $this->irc->replies[0]);
    }

    private function operState(): NetworkState
    {
        $state = new NetworkState();
        $state->introduceUser('001AAAAAA', 'JuanJo', null, 'ro');

        return $state;
    }

    #[Test]
    public function itReportsAnInvalidNickInsteadOfThrowing(): void
    {
        $this->handler->handle($this->privmsg('status no:valido'), $this->state);

        self::assertSame(['001AAAAAA: That nickname is not registered.'], $this->irc->replies);
    }

    #[Test]
    public function anOperCanResetAPasswordAndItIsSentByMemo(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $oper = $this->operState();
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('SENDPASS JuanJo', '001AAAAAA'), $oper);

        self::assertSame(['001AAAAAA: Password reset for JuanJo. A memo with the temporary password has been sent.'], $this->irc->replies);
        self::assertCount(1, $this->memos->forRecipient('JuanJo'));

        $memo = $this->memos->forRecipient('JuanJo')[0];
        self::assertSame('NickServ', $memo->sender);
        self::assertStringContainsString('temporary password is:', $memo->body);

        $plain = (string) preg_replace('/.*temporary password is: /', '', $memo->body);
        self::assertSame(IdentifyResultForTest::NewPasswordWorks, $this->identifyWith($plain));
    }

    #[Test]
    public function nonOpersCannotUseSendPass(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('SENDPASS JuanJo'), $this->state);

        self::assertSame(['001AAAAAA: This command is restricted to IRC operators.'], $this->irc->replies);
        self::assertSame([], $this->memos->forRecipient('JuanJo'));
    }

    #[Test]
    public function sendPassRejectsAnUnknownAccount(): void
    {
        $oper = $this->operState();

        $this->handler->handle($this->privmsg('SENDPASS Nobody', '001AAAAAA'), $oper);

        self::assertSame(['001AAAAAA: Nobody is not registered.'], $this->irc->replies);
    }

    #[Test]
    public function anOperCanResetAPasswordAndItIsSentByEmail(): void
    {
        $this->handler->handle($this->privmsg('register hunter2 user@example.com'), $this->state);
        $oper = $this->operState();
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('SENDNEWPASS JuanJo', '001AAAAAA'), $oper);

        self::assertSame(["001AAAAAA: A new temporary password has been sent to JuanJo's email."], $this->irc->replies);
        self::assertCount(2, $this->emailSender->sent);

        $email = end($this->emailSender->sent);
        self::assertIsArray($email);
        self::assertSame('user@example.com', $email['to']);
        self::assertStringContainsString('Contraseña temporal restablecida', $email['subject']);
        self::assertStringContainsString('Un operador ha restablecido la contraseña', $email['body']);
        self::assertStringContainsString('Tu contraseña temporal es:', $email['body']);

        self::assertSame(1, preg_match('/Tu contraseña temporal es: ([^\s]+)/', $email['body'], $matches));
        $plain = $matches[1];
        self::assertSame(IdentifyResultForTest::NewPasswordWorks, $this->identifyWith($plain));
    }

    #[Test]
    public function nonOpersCannotUseSendNewPass(): void
    {
        $this->handler->handle($this->privmsg('register hunter2 user@example.com'), $this->state);
        $this->irc->replies = [];
        $this->emailSender->sent = [];

        $this->handler->handle($this->privmsg('SENDNEWPASS JuanJo'), $this->state);

        self::assertSame(['001AAAAAA: This command is restricted to IRC operators.'], $this->irc->replies);
        self::assertSame([], $this->emailSender->sent);
    }

    #[Test]
    public function sendNewPassRejectsAnUnknownAccount(): void
    {
        $oper = $this->operState();

        $this->handler->handle($this->privmsg('SENDNEWPASS Nobody', '001AAAAAA'), $oper);

        self::assertSame(['001AAAAAA: Nobody is not registered.'], $this->irc->replies);
        self::assertSame([], $this->emailSender->sent);
    }

    #[Test]
    public function sendNewPassReportsMissingEmail(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $oper = $this->operState();
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('SENDNEWPASS JuanJo', '001AAAAAA'), $oper);

        self::assertSame(['001AAAAAA: JuanJo has no email set.'], $this->irc->replies);
        self::assertSame([], $this->emailSender->sent);
    }

    #[Test]
    public function itSetsAndClearsEmail(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->state->applyModeChange('001AAAAAA', '+r');
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('SET EMAIL new@example.org'), $this->state);

        self::assertSame('new@example.org', $this->accounts->findByNick(new Nick('JuanJo'))?->email);
        self::assertSame(['001AAAAAA: EMAIL setting updated.'], $this->irc->replies);
    }

    #[Test]
    public function itSetsAutomode(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->state->applyModeChange('001AAAAAA', '+r');
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('SET AUTOMODE +x'), $this->state);

        self::assertSame('+x', $this->accounts->findByNick(new Nick('JuanJo'))?->automode);
    }

    #[Test]
    public function itSetsAutomodeViaStandaloneCommand(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->state->applyModeChange('001AAAAAA', '+r');
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('AUTOMODE JuanJo +x'), $this->state);

        self::assertSame('x', $this->accounts->findByNick(new Nick('JuanJo'))?->automode);
        self::assertSame(['001AAAAAA: AutoMode for JuanJo set.'], $this->irc->replies);
    }

    #[Test]
    public function itClearsAutomodeViaStandaloneCommand(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->state->applyModeChange('001AAAAAA', '+r');
        $this->handler->handle($this->privmsg('AUTOMODE JuanJo +x'), $this->state);
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('AUTOMODE JuanJo'), $this->state);

        self::assertNull($this->accounts->findByNick(new Nick('JuanJo'))?->automode);
        self::assertSame(['001AAAAAA: AutoMode for JuanJo cleared.'], $this->irc->replies);
    }

    #[Test]
    public function itRejectsBlockedAutomodeModes(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->state->applyModeChange('001AAAAAA', '+r');
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('AUTOMODE JuanJo +o'), $this->state);

        self::assertNull($this->accounts->findByNick(new Nick('JuanJo'))?->automode);
        self::assertSame(['001AAAAAA: Mode o cannot be set via AUTOMODE.'], $this->irc->replies);
    }

    #[Test]
    public function itRejectsAutomodeChangesForAnotherUser(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->state->applyModeChange('001AAAAAA', '+r');
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('AUTOMODE Other +x'), $this->state);

        self::assertSame(['001AAAAAA: You can only change your own automode.'], $this->irc->replies);
    }

    #[Test]
    public function anOperCanChangeAnotherUsersAutomode(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $oper = $this->operState();
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('AUTOMODE JuanJo +x', '001AAAAAA'), $oper);

        self::assertSame('x', $this->accounts->findByNick(new Nick('JuanJo'))?->automode);
        self::assertSame(['001AAAAAA: AutoMode for JuanJo set.'], $this->irc->replies);
    }

    #[Test]
    public function automodeRequiresIdentification(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('AUTOMODE JuanJo +x'), $this->state);

        self::assertSame(['001AAAAAA: You must be identified to change automode.'], $this->irc->replies);
    }

    #[Test]
    public function itSetsKillProtection(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->state->applyModeChange('001AAAAAA', '+r');

        $this->handler->handle($this->privmsg('SET KILL QUICK'), $this->state);

        self::assertSame('QUICK', $this->accounts->findByNick(new Nick('JuanJo'))?->kill);
    }

    #[Test]
    public function itRejectsAnInvalidKillValue(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->state->applyModeChange('001AAAAAA', '+r');
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('SET KILL MAYBE'), $this->state);

        self::assertNull($this->accounts->findByNick(new Nick('JuanJo'))?->kill);
        self::assertSame(['001AAAAAA: Syntax: SET KILL ON|QUICK|OFF'], $this->irc->replies);
    }

    #[Test]
    public function setRequiresIdentification(): void
    {
        $this->handler->handle($this->privmsg('register hunter2'), $this->state);
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('SET URL https://example.org'), $this->state);

        self::assertSame(['001AAAAAA: You must be identified to change your settings.'], $this->irc->replies);
    }

    #[Test]
    public function itRejectsBlacklistedEmailDomains(): void
    {
        $oper = $this->operState();
        $this->handler->handle($this->privmsg('BLACKMAIL ADD badmail.com', '001AAAAAA'), $oper);
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('register hunter2 user@badmail.com'), $this->state);

        self::assertSame(['001AAAAAA: That email domain is not allowed.'], $this->irc->replies);
        self::assertNull($this->accounts->findByNick(new Nick('JuanJo')));
    }

    #[Test]
    public function opersCanManageTheEmailBlacklist(): void
    {
        $oper = $this->operState();

        $this->handler->handle($this->privmsg('BLACKMAIL ADD badmail.com', '001AAAAAA'), $oper);
        $this->handler->handle($this->privmsg('BLACKMAIL ADD evil.org', '001AAAAAA'), $oper);
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('BLACKMAIL LIST', '001AAAAAA'), $oper);

        self::assertSame(['001AAAAAA: 1. badmail.com', '001AAAAAA: 2. evil.org'], $this->irc->replies);
    }

    #[Test]
    public function nonOpersCannotUseBlackmail(): void
    {
        $this->handler->handle($this->privmsg('BLACKMAIL ADD badmail.com'), $this->state);

        self::assertSame(['001AAAAAA: This command is restricted to IRC operators.'], $this->irc->replies);
    }

    #[Test]
    public function vregPutsRegistrationIntoPendingState(): void
    {
        $oper = $this->operState();
        $this->handler->handle($this->privmsg('VREG ON', '001AAAAAA'), $oper);
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('register hunter2 user@example.com'), $this->state);

        self::assertNull($this->accounts->findByNick(new Nick('JuanJo')));
        self::assertNotNull($this->pendings->findByNick(new Nick('JuanJo')));
        self::assertSame(['001AAAAAA: A validation code has been sent to your email. Use VALIDAR <code> to complete registration.'], $this->irc->replies);
    }

    #[Test]
    public function validarCompletesPendingRegistration(): void
    {
        $oper = $this->operState();
        $this->handler->handle($this->privmsg('VREG ON', '001AAAAAA'), $oper);
        $this->handler->handle($this->privmsg('register hunter2 user@example.com'), $this->state);
        $pending = $this->pendings->findByNick(new Nick('JuanJo'));
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg(sprintf('VALIDAR %s', $pending->code), '001AAAAAA'), $this->state);

        self::assertNotNull($this->accounts->findByNick(new Nick('JuanJo')));
        self::assertNull($this->pendings->findByNick(new Nick('JuanJo')));
    }

    #[Test]
    public function validarRejectsAWrongCode(): void
    {
        $oper = $this->operState();
        $this->handler->handle($this->privmsg('VREG ON', '001AAAAAA'), $oper);
        $this->handler->handle($this->privmsg('register hunter2 user@example.com'), $this->state);
        $this->irc->replies = [];

        $this->handler->handle($this->privmsg('VALIDAR 000000', '001AAAAAA'), $this->state);

        self::assertNull($this->accounts->findByNick(new Nick('JuanJo')));
        self::assertNotNull($this->pendings->findByNick(new Nick('JuanJo')));
        self::assertSame(['001AAAAAA: The validation code is incorrect.'], $this->irc->replies);
    }

    private function privmsg(string $text, string $uid = '001AAAAAA'): IrcMessage
    {
        return new IrcMessage('001AAAAAA', 'PRIVMSG', ['NiCK'], $text);
    }
}


enum IdentifyResultForTest
{
    case NewPasswordWorks;
    case Other;
}

final class NoChannels implements ChannelRepositoryInterface
{
    public function __construct(
        private ?string $name = null,
        private ?string $founder = null,
    ) {
    }

    public function find(ChannelName $name): ?Channel
    {
        return null === $this->name ? null : new Channel(new ChannelName($this->name), (string) $this->founder, new \DateTimeImmutable());
    }

    public function save(Channel $channel): void
    {
    }

    public function updateTopic(Channel $channel): void
    {
    }

    public function updateFounder(Channel $channel): void
    {
    }

    public function updateSuccessor(Channel $channel): void
    {
    }

    public function updateSetting(ChannelName $name, ChannelSetting $setting, ?string $value): void
    {
    }

    public function updateSuspension(Channel $channel): void
    {
    }

    public function delete(ChannelName $name): void
    {
    }

    public function all(): array
    {
        return null === $this->name ? [] : [new Channel(new ChannelName($this->name), (string) $this->founder, new \DateTimeImmutable())];
    }
}
