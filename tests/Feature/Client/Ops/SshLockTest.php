<?php

namespace Tests\Feature\Client\Ops;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Locking SSH to keys never locks the owner out: it starts only when a key gives a lasting, full sign-in, and it is put
 * back unless a new session with such a key follows. tests/deploy/ssh-lock.sh proves it on a real sshd in CI.
 */
class SshLockTest extends TestCase
{
    private string $root;

    private string $work;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = str_replace('\\', '/', dirname(__DIR__, 4));
        $this->work = str_replace('\\', '/', sys_get_temp_dir()).'/central-ssh-lock-'.bin2hex(random_bytes(6));
        mkdir("{$this->work}/conf.d", recursive: true);
        file_put_contents("{$this->work}/conf.d/50-cloud-init.conf", "PasswordAuthentication yes\n");
        foreach (['owner', 'limited'] as $name) {
            (new Process(['ssh-keygen', '-q', '-t', 'ed25519', '-N', '', '-C', "{$name} restrict", '-f', $name], $this->work))->mustRun();
        }
        $this->stub('id', 'echo 0');
        $this->stub('sshd', 'exit 0');
        $this->stub('systemctl', 'echo "$*" >> systemctl.calls');
        $this->stub('journalctl', 'cat journal 2>/dev/null || true');
        $this->stub('sleep', 'exit 0');
        $this->keys($this->publicKey('owner'));
    }

    protected function tearDown(): void
    {
        foreach (['conf.d', 'backup', '.'] as $folder) {
            array_map(unlink(...), array_filter(glob("{$this->work}/{$folder}/*") ?: [], is_file(...)));
        }
        array_map(rmdir(...), array_filter(["{$this->work}/conf.d", "{$this->work}/backup", $this->work], is_dir(...)));
        parent::tearDown();
    }

    public function test_nothing_changes_while_no_key_gives_a_lasting_full_sign_in(): void
    {
        $limited = $this->publicKey('limited');
        foreach (['', "# {$limited}", "restrict,pty {$limited}", "expiry-time=\"20270105\" {$limited}", "no-pty {$limited}", "command=\"uptime\" {$limited}", 'not a key'] as $line) {
            $this->keys($line);

            $lock = $this->lock();

            $this->assertSame(1, $lock->getExitCode(), $line);
            $this->assertStringContainsString('Nothing was changed', $lock->getOutput(), $line);
            $this->assertSame(['50-cloud-init.conf'], $this->sshdFiles(), $line);
            $this->assertSame([], $this->restarts(), $line);
        }
    }

    public function test_nothing_changes_while_sudo_as_central_is_not_proven(): void
    {
        $this->signedInWith('owner');

        $lock = $this->lock(sudoUser: '');

        $this->assertSame(1, $lock->getExitCode());
        $this->assertStringContainsString('Nothing was changed', $lock->getOutput());
        $this->assertSame(['50-cloud-init.conf'], $this->sshdFiles());
        $this->assertSame([], $this->restarts());
    }

    public function test_it_stays_locked_once_a_new_session_with_such_a_key_follows(): void
    {
        $this->keys("expiry-time=\"20270105\" {$this->publicKey('limited')}", "from=\"203.0.113.0/24\" {$this->publicKey('owner')}");
        $this->signedInWith('owner');

        $lock = $this->lock();

        $this->assertSame(0, $lock->getExitCode(), $lock->getOutput().$lock->getErrorOutput());
        $this->assertStringContainsString('ssh central@erp.example.co.id', $lock->getOutput(), 'says what to do meanwhile');
        $this->assertSame(['00-central.conf'], $this->sshdFiles());
        $this->assertFileEquals("{$this->root}/deploy/sshd/00-central.conf", "{$this->work}/conf.d/00-central.conf");
        $this->assertFileExists("{$this->work}/backup/50-cloud-init.conf");
        $this->assertSame(['restart ssh'], $this->restarts());
    }

    public function test_it_is_put_back_when_nobody_signs_in(): void
    {
        $this->assertPutBack($this->lock());
    }

    public function test_a_session_with_a_key_that_ends_does_not_count(): void
    {
        $this->keys("expiry-time=\"20270105\" {$this->publicKey('limited')}", $this->publicKey('owner'));
        $this->signedInWith('limited');

        $this->assertPutBack($this->lock());
    }

    public function test_it_is_put_back_when_the_run_is_cut_off(): void
    {
        $this->stub('sleep', 'kill -HUP "$PPID"');

        $this->assertPutBack($this->lock(wait: 60));
    }

    public function test_it_is_put_back_when_sshd_refuses_the_file(): void
    {
        $this->signedInWith('owner');
        $this->stub('sshd', 'echo "bad configuration option" >&2; exit 255');

        $this->assertPutBack($this->lock(), restarts: 1);
    }

    public function test_an_earlier_version_of_the_file_comes_back_too(): void
    {
        file_put_contents("{$this->work}/conf.d/00-central.conf", "PasswordAuthentication no\n");

        $this->assertSame(1, $this->lock()->getExitCode());

        $this->assertSame(['00-central.conf', '50-cloud-init.conf'], $this->sshdFiles());
        $this->assertSame(['restart ssh', 'restart ssh'], $this->restarts());
        $this->assertSame("PasswordAuthentication no\n", file_get_contents("{$this->work}/conf.d/00-central.conf"));
    }

    public function test_a_locked_server_is_left_as_it_is(): void
    {
        unlink("{$this->work}/conf.d/50-cloud-init.conf");
        copy("{$this->root}/deploy/sshd/00-central.conf", "{$this->work}/conf.d/00-central.conf");

        $lock = $this->lock();

        $this->assertSame(0, $lock->getExitCode(), $lock->getOutput().$lock->getErrorOutput());
        $this->assertSame([], $this->restarts());
    }

    private function assertPutBack(Process $lock, int $restarts = 2): void
    {
        $this->assertSame(1, $lock->getExitCode(), $lock->getOutput().$lock->getErrorOutput());
        $this->assertStringContainsString('SSH is as it was', $lock->getOutput());
        $this->assertSame(['50-cloud-init.conf'], $this->sshdFiles());
        $this->assertSame("PasswordAuthentication yes\n", file_get_contents("{$this->work}/conf.d/50-cloud-init.conf"));
        $this->assertSame(array_fill(0, $restarts, 'restart ssh'), $this->restarts());
    }

    /** The script, with this test's own id, sshd, systemctl, journalctl and sleep found first. */
    private function lock(int $wait = 0, string $sudoUser = 'central'): Process
    {
        $process = new Process(
            ['bash', '-c', 'PATH="$PWD:$PATH"; export PATH; exec bash "$0" erp.example.co.id', "{$this->root}/deploy/ssh-lock.sh"],
            $this->work,
            ['AUTHORIZED_KEYS' => 'authorized_keys', 'SSHD_DIR' => 'conf.d', 'SSHD_BACKUP_DIR' => 'backup', 'SSH_LOCK_WAIT' => (string) $wait, 'SUDO_USER' => $sudoUser],
        );
        $process->run();

        return $process;
    }

    private function keys(string ...$lines): void
    {
        file_put_contents("{$this->work}/authorized_keys", implode("\n", $lines)."\n");
    }

    private function publicKey(string $name): string
    {
        return trim((string) file_get_contents("{$this->work}/{$name}.pub"));
    }

    private function signedInWith(string $name): void
    {
        $fingerprint = explode(' ', (new Process(['ssh-keygen', '-lf', "{$name}.pub"], $this->work))->mustRun()->getOutput())[1];
        file_put_contents("{$this->work}/journal", "Connection closed by 198.51.100.4 port 40022 [preauth]\nAccepted publickey for central from 203.0.113.7 port 51234 ssh2: ED25519 {$fingerprint}\n");
    }

    /** @return list<string> */
    private function sshdFiles(): array
    {
        return array_map(basename(...), glob("{$this->work}/conf.d/*") ?: []);
    }

    /** @return list<string> */
    private function restarts(): array
    {
        return is_file("{$this->work}/systemctl.calls") ? file("{$this->work}/systemctl.calls", FILE_IGNORE_NEW_LINES) : [];
    }

    private function stub(string $name, string $body): void
    {
        file_put_contents("{$this->work}/{$name}", "#!/usr/bin/env bash\n{$body}\n");
        chmod("{$this->work}/{$name}", 0755);
    }
}
