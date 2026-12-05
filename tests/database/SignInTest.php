<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Libraries\Auth;
use App\Libraries\MemberAccounts;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * Signing in, with a database in memory and CodeIgniter's mocks for the session and e-mail (nothing is sent):
 * - the member sign-in doesn't tell whether an address has an account – same answers in the same order, in every case;
 * - signing out ends the session under every ID it had, a new address ends a member's sessions everywhere.
 *
 * @internal
 */
final class SignInTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    private const MEMBER = 'anna@example.org';   // has a member account
    private const NOBODY = 'nobody@example.org'; // has none
    private const ADMIN  = 'admin@example.org';
    private const ADMIN_PASSWORD = 'Admin-Test-Password-1';

    private int $memberId;

    private int $accountId;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['remember_tokens', 'login_throttle', 'audit_log', 'users', 'members'] as $table) {
            $this->db->table($table)->emptyTable();
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table('members')->insert(['member_no' => '1', 'first_name' => 'Anna', 'last_name' => 'Test',
            'email' => self::MEMBER, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $this->memberId = (int) $this->db->insertID();
        $this->db->table('users')->insert(['name' => 'Anna Test', 'email' => self::MEMBER, 'password_hash' => '',
            'role' => 'member', 'member_id' => $this->memberId, 'created_at' => $now]);
        $this->accountId = (int) $this->db->insertID();
        $this->db->table('users')->insert(['name' => 'Admin Test', 'email' => self::ADMIN, 'role' => 'admin',
            'password_hash' => password_hash(self::ADMIN_PASSWORD, PASSWORD_DEFAULT), 'created_at' => $now]);
    }

    public function testTheAnswersDontTellWhoHasAnAccount(): void
    {
        $member = $this->wrongCodes(self::MEMBER);
        $this->assertSame([self::MEMBER], $this->mailedTo(), 'the member gets a code');

        $nobody = $this->wrongCodes(self::NOBODY);
        $this->assertSame([], $this->mailedTo(), 'an address without an account gets nothing');

        $this->assertSame($member, $nobody);
        $this->assertSame(Auth::loginFailedMessage(), end($member), 'the fifth wrong code locks – for both');
    }

    public function testAnExpiredCodeLooksTheSame(): void
    {
        $answers = [];
        foreach ([self::MEMBER, self::NOBODY] as $email) {
            $this->newBrowser();
            $auth = new Auth();
            $auth->requestMemberLoginCode($email);
            $_SESSION['2fa_expires'] = time() - 1; // ten minutes later
            $answers[$email] = $auth->verifyLoginCode('123456');
        }
        $this->assertSame($answers[self::MEMBER], $answers[self::NOBODY]);
        $this->assertStringContainsString('expired', $answers[self::MEMBER]);
    }

    public function testEachBrowserKeepsItsOwnCode(): void
    {
        $answers = [];
        foreach ([self::MEMBER, self::NOBODY] as $email) {
            $this->clearThrottling();
            $this->newBrowser();
            (new Auth())->requestMemberLoginCode($email);
            $first = $_SESSION;
            $this->newBrowser();
            (new Auth())->requestMemberLoginCode($email);
            $second = $_SESSION;

            $_SESSION         = $first;
            $answers[$email]  = [(new Auth())->verifyLoginCode($this->wrongCode())];
            $_SESSION         = $second;
            $answers[$email][] = (new Auth())->verifyLoginCode($this->wrongCode());
        }
        // A shared code would have counted both wrong tries ("3 attempts left" in the second browser)
        $this->assertSame($answers[self::MEMBER], $answers[self::NOBODY]);
        $this->assertSame($answers[self::MEMBER][0], $answers[self::MEMBER][1]);
    }

    public function testOnlyTheMailedCodeSignsIn(): void
    {
        $this->newBrowser();
        $auth = new Auth();
        $auth->requestMemberLoginCode(self::MEMBER);
        $this->assertTrue($auth->verifyLoginCode($this->mailedCode()));
        $this->assertSame($this->accountId, (int) $_SESSION['uid']);

        // Without an account no code works – not even one that matches what is kept for the pending sign-in
        $this->newBrowser();
        $auth = new Auth();
        $auth->requestMemberLoginCode(self::NOBODY);
        $_SESSION['2fa_code'] = password_hash('123456', PASSWORD_DEFAULT);
        $this->assertIsString($auth->verifyLoginCode('123456'));
        $this->assertArrayNotHasKey('uid', $_SESSION);
    }

    public function testStaffSignInWithPasswordAndCode(): void
    {
        $this->newBrowser();
        $auth = new Auth();
        $user = $auth->attemptLogin(self::ADMIN, self::ADMIN_PASSWORD);
        $this->assertIsArray($user);
        $auth->sendLoginCode($user);
        $this->assertSame([self::ADMIN], $this->mailedTo());
        $this->assertTrue($auth->verifyLoginCode($this->mailedCode()));
        $this->assertTrue($auth->isAdmin());
    }

    public function testSigningOutEndsTheSessionUnderEveryId(): void
    {
        $this->signIn();
        $replaced = $_SESSION; // the data a session ID keeps after CodeIgniter replaced it
        $this->signIn();       // another browser
        $otherBrowser = $_SESSION;

        $_SESSION = $replaced;
        (new Auth())->logout();

        $_SESSION = $replaced;
        $this->assertNull((new Auth())->user(), 'the replaced ID is signed out too');
        $_SESSION = $otherBrowser;
        $this->assertNotNull((new Auth())->user(), 'other sign-ins go on');
    }

    public function testANewAddressSignsTheMemberOutEverywhere(): void
    {
        $this->signIn(remember: true);
        $session = $_SESSION;
        $this->assertSame(1, $this->db->table('remember_tokens')->where('user_id', $this->accountId)->countAllResults());

        $this->db->table('members')->where('id', $this->memberId)->update(['email' => 'anna.new@example.org']);
        (new MemberAccounts())->sync($this->memberId);

        $_SESSION = $session;
        $this->assertNull((new Auth())->user());
        $this->assertSame(0, $this->db->table('remember_tokens')->where('user_id', $this->accountId)->countAllResults());
    }

    // ------------------------------------------------------------------------------------------- helpers

    /** Sign in with $email, then type wrong codes until the sign-in ends: every answer the visitor sees. */
    private function wrongCodes(string $email): array
    {
        $this->clearThrottling();
        $this->newBrowser();
        $auth    = new Auth();
        $answers = [$auth->requestMemberLoginCode($email) ?? '(code requested)'];
        while ($auth->hasPendingLogin() && count($answers) < 10) {
            $answers[] = $auth->verifyLoginCode($this->wrongCode());
        }

        return $answers;
    }

    /** Sign in the member (with the code from the e-mail). */
    private function signIn(bool $remember = false): void
    {
        $this->newBrowser();
        $auth = new Auth();
        $auth->requestMemberLoginCode(self::MEMBER);
        $this->assertTrue($auth->verifyLoginCode($this->mailedCode(), $remember));
    }

    /** A fresh session, and no e-mail sent yet. */
    private function newBrowser(): void
    {
        $_SESSION                 = [];
        service('email')->archive = [];
    }

    private function clearThrottling(): void
    {
        $this->db->table('login_throttle')->emptyTable();
    }

    /** @return list<string> recipients of the e-mail sent since newBrowser() */
    private function mailedTo(): array
    {
        return array_values(service('email')->archive['recipients'] ?? []);
    }

    private function mailedCode(): string
    {
        $this->assertMatchesRegularExpression('/^\s*(\d{6})$/m', (string) (service('email')->archive['altMessage'] ?? ''));
        preg_match('/^\s*(\d{6})$/m', (string) service('email')->archive['altMessage'], $m);

        return $m[1];
    }

    /** A code that is surely wrong (not the one in the e-mail, if one was sent). */
    private function wrongCode(): string
    {
        preg_match('/^\s*(\d{6})$/m', (string) (service('email')->archive['altMessage'] ?? ''), $m);

        return ($m[1] ?? '') === '000001' ? '000002' : '000001';
    }
}
