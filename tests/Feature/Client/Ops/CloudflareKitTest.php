<?php

namespace Tests\Feature\Client\Ops;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Cloudflare in front of the site: Caddy believes only Cloudflare's own addresses about who the visitor is and tells
 * PHP that address, and the web ports are closed to everyone else only once the site really answers through
 * Cloudflare. tests/deploy/visitor-address.sh proves the first half on a real Caddy in CI.
 */
class CloudflareKitTest extends TestCase
{
    private string $root;

    private string $work;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = str_replace('\\', '/', dirname(__DIR__, 4));
        $this->work = str_replace('\\', '/', sys_get_temp_dir()).'/central-cloudflare-'.bin2hex(random_bytes(6));
        mkdir($this->work);
        file_put_contents("{$this->work}/Caddyfile", "{\n    servers {\n    }\n}\nerp.example.co.id {\n}\nwww.erp.example.co.id {\n}\n");
        file_put_contents("{$this->work}/access.log", '{"request":{"remote_ip":"172.64.0.9","client_ip":"203.0.113.9","headers":{"Cf-Ray":["x"]}}}'."\n");
        $this->stub('id', 'echo 0');
        // ufw: remembers every call; lists one rule of an earlier list until that rule is deleted.
        $this->stub('ufw', <<<'SH'
            echo "$*" >> ufw.calls
            case "$*" in
                status) printf 'Status: active\n\n80,443/tcp                 ALLOW       173.245.48.0/20            # cloudflare\n' ;;
                'status numbered') grep -q '^--force delete 3$' ufw.calls || printf '[ 1] OpenSSH    ALLOW IN    Anywhere\n[ 3] 80,443/tcp    ALLOW IN    192.0.2.0/24    # cloudflare\n' ;;
            esac
            SH);
        $this->stub('openssl', 'cat >/dev/null; exit 0');
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob("{$this->work}/*") ?: []);
        rmdir($this->work);
        parent::tearDown();
    }

    public function test_caddy_believes_only_cloudflare_about_the_visitor_and_tells_php_that_address(): void
    {
        $caddyfile = $this->caddyfile();

        $this->assertMatchesRegularExpression('/^\{\n    servers \{\n        trusted_proxies static (\S+ )+\S+\n        client_ip_headers Cf-Connecting-Ip\n    \}\n\}$/m', $caddyfile);
        foreach ($this->ranges() as $range) {
            $this->assertStringContainsString($range, $caddyfile);
        }
        $this->assertStringNotContainsString('private_ranges', $caddyfile, 'nobody else is believed');
        $this->assertStringContainsString('env REMOTE_ADDR {client_ip}', $caddyfile);
        $this->assertStringNotContainsString('__', $caddyfile, 'every placeholder is filled in');
        $this->assertStringContainsString("\nerp.example.co.id {\n", $caddyfile);
        $this->assertStringNotContainsString('monitor.', $caddyfile, 'no monitor site without its password');

        $withMonitor = $this->caddyfile(['MONITOR_USER' => 'owner', 'MONITOR_HASH' => '$2a$14$abc/def.ghi']);
        $this->assertStringContainsString("\nmonitor.erp.example.co.id {\n", $withMonitor);
        $this->assertStringContainsString('owner $2a$14$abc/def.ghi', $withMonitor);
    }

    public function test_the_address_list_is_ranges_and_nothing_wider(): void
    {
        $this->assertGreaterThan(15, count($this->ranges()));
        foreach ($this->ranges() as $range) {
            [$address, $bits] = explode('/', $range);
            $v6 = str_contains($address, ':');
            $this->assertNotFalse(filter_var($address, FILTER_VALIDATE_IP), $range);
            $this->assertGreaterThanOrEqual($v6 ? 29 : 12, (int) $bits, "{$range} is no wider than Cloudflare's own");
        }
    }

    public function test_every_script_writes_the_caddyfile_through_one_script_that_checks_it_first(): void
    {
        $caddy = $this->read('deploy/caddy.sh');
        $this->assertStringContainsString('signed-by=/etc/apt/keyrings/caddy.gpg', $caddy);
        $this->assertStringNotContainsString('| bash', $caddy, 'no installer piped to a shell');
        $this->assertLessThan(strpos($caddy, 'mv -f'), strpos($caddy, 'caddy validate'), 'checked before it replaces the old one');
        $this->assertStringContainsString('runuser -u caddy', $caddy, 'checked as the caddy user, so the log files stay its own');
        foreach (['deploy/provision.sh', 'deploy/harden.sh'] as $script) {
            $this->assertStringContainsString('/caddy.sh" "$DOMAIN"', $this->read($script));
            $this->assertStringNotContainsString('> /etc/caddy/Caddyfile', $this->read($script));
        }
        $this->assertStringContainsString('central-cloudflare.yaml', $this->read('deploy/harden.sh'), "CrowdSec never bans Cloudflare's own addresses");
    }

    public function test_the_web_ports_stay_open_while_the_site_does_not_answer_through_cloudflare(): void
    {
        $this->curl(proxied: ['erp.example.co.id']);

        $close = $this->cloudflare('close');

        $this->assertSame(1, $close->getExitCode(), $close->getOutput().$close->getErrorOutput());
        $this->assertStringContainsString('NO   www.erp.example.co.id', $close->getOutput());
        $this->assertStringContainsString('Nothing was changed', $close->getOutput());
        $this->assertSame(['status'], $this->ufwCalls());
    }

    public function test_closing_lets_cloudflare_in_before_it_shuts_everyone_else_out(): void
    {
        $this->curl(proxied: ['erp.example.co.id', 'www.erp.example.co.id']);

        $close = $this->cloudflare('close');

        $this->assertSame(0, $close->getExitCode(), $close->getOutput().$close->getErrorOutput());
        $calls = $this->ufwCalls();
        $this->assertContains('--force delete 3', $calls, 'a range of an earlier list goes');
        foreach ($this->ranges() as $range) {
            $this->assertContains("allow proto tcp from {$range} to any port 80,443 comment cloudflare", $calls);
        }
        $lastIn = max(array_keys(preg_grep('/^allow proto tcp from/', $calls)));
        $this->assertGreaterThan($lastIn, array_search('delete allow 80', $calls, true));
        $this->assertGreaterThan($lastIn, array_search('delete allow 443', $calls, true));
        $this->assertEmpty(preg_grep('/OpenSSH|(^| )22$|port 22/', $calls), 'SSH is not touched');
    }

    public function test_opening_lets_everyone_in_again_before_the_cloudflare_rules_go(): void
    {
        $open = $this->cloudflare('open');

        $this->assertSame(0, $open->getExitCode(), $open->getErrorOutput());
        $calls = $this->ufwCalls();
        $this->assertSame(['allow 80', 'allow 443'], array_slice($calls, 0, 2));
        $this->assertContains('--force delete 3', $calls);
        $this->assertNotContains('delete allow 80', $calls);
    }

    public function test_the_check_passes_when_all_is_right_and_changes_nothing(): void
    {
        $this->curl(proxied: ['erp.example.co.id', 'www.erp.example.co.id']);

        $check = $this->cloudflare('check');

        $this->assertSame(0, $check->getExitCode(), $check->getOutput().$check->getErrorOutput());
        $this->assertStringNotContainsString('NO ', $check->getOutput());
        $this->assertSame([], $this->ufwCalls());
    }

    public function test_the_check_names_what_cloudflare_was_left_to_change_on_the_pages(): void
    {
        $this->curl(proxied: ['erp.example.co.id', 'www.erp.example.co.id'], page: '<a href="/cdn-cgi/l/email-protection">[email&#160;protected]</a><script src="https://static.cloudflareinsights.com/beacon.min.js"></script>', challenged: false, list: "192.0.2.0/24\n");
        file_put_contents("{$this->work}/access.log", '{"request":{"remote_ip":"172.64.0.9","client_ip":"172.64.0.9","headers":{"Cf-Ray":["x"]}}}'."\n");

        $check = $this->cloudflare('check');

        $this->assertSame(1, $check->getExitCode());
        foreach (['Email Address Obfuscation', 'Web Analytics', '/admin/login', '/portal/login', '/portal/password-reset/request', 'address list', "visitor's address"] as $needle) {
            $this->assertMatchesRegularExpression('/^  NO .*'.preg_quote($needle, '/').'/m', $check->getOutput());
        }
    }

    /** @param  array<string, string>  $env */
    private function caddyfile(array $env = []): string
    {
        $process = new Process(['bash', "{$this->root}/deploy/caddy.sh", '--print', 'erp.example.co.id'], env: $env);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());

        return $process->getOutput();
    }

    /** @return list<string> */
    private function ranges(): array
    {
        return array_values(array_filter(array_map(fn (string $line) => trim((string) preg_replace('/#.*/', '', $line)), explode("\n", $this->read('deploy/cloudflare-ips.txt')))));
    }

    /** The script, with this test's own ufw, curl, id and openssl found first. */
    private function cloudflare(string $command): Process
    {
        $process = new Process(['bash', '-c', 'PATH="$PWD:$PATH"; export PATH; exec bash "$0" "$1"', "{$this->root}/deploy/cloudflare.sh", $command], $this->work, ['CADDYFILE' => 'Caddyfile', 'ACCESS_LOG' => 'access.log']);
        $process->run();

        return $process;
    }

    /** @param  list<string>  $proxied  the names that answer through Cloudflare */
    private function curl(array $proxied, string $page = '<a href="mailto:halo@example.co.id">halo@example.co.id</a>', bool $challenged = true, ?string $list = null): void
    {
        file_put_contents("{$this->work}/list", $list ?? implode("\n", $this->ranges())."\n");
        file_put_contents("{$this->work}/page", $page);
        $rays = implode('|', array_map(fn (string $host) => "https://{$host}/", $proxied));
        $challenge = $challenged ? "printf 'HTTP/2 403\\r\\ncf-ray: 1\\r\\ncf-mitigated: challenge\\r\\n'" : "printf 'HTTP/2 200\\r\\ncf-ray: 1\\r\\n'";
        $this->stub('curl', <<<SH
            for url; do :; done
            case "\$url" in
                */ips-v4) cat list ;;
                */ips-v6) : ;;
                {$rays}) printf 'HTTP/2 200\\r\\ncf-ray: 1\\r\\n' ;;
                */kontak) cat page ;;
                */login|*/password-reset/request) {$challenge} ;;
                *) printf 'HTTP/2 200\\r\\nserver: Caddy\\r\\n' ;;
            esac
            SH);
    }

    private function stub(string $name, string $body): void
    {
        file_put_contents("{$this->work}/{$name}", "#!/usr/bin/env bash\n{$body}\n");
        chmod("{$this->work}/{$name}", 0755);
    }

    /** @return list<string> */
    private function ufwCalls(): array
    {
        return is_file("{$this->work}/ufw.calls") ? file("{$this->work}/ufw.calls", FILE_IGNORE_NEW_LINES) : [];
    }

    private function read(string $path): string
    {
        $this->assertFileExists("{$this->root}/{$path}");

        return (string) file_get_contents("{$this->root}/{$path}");
    }
}
