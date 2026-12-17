<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Tests\Support;

use OxidNova\Kernel\Kernel;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A migrated runtime with an empty database, and the calls that a merchant application and an operator make.
 * One kernel object serves all requests, as one FrankenPHP worker does.
 */
final readonly class Api
{
    private function __construct(private FixtureProject $project, public Kernel $kernel)
    {
    }

    public static function boot(): self
    {
        return self::bootProject(FixtureProject::create());
    }

    /**
     * @param FixtureProject $project a runtime project, for example with a fixture module
     */
    public static function bootProject(FixtureProject $project): self
    {
        TestDatabase::reset();
        TestDatabase::giveToKernel(TestDatabase::url());
        $project->migrate();

        return new self($project, $project->kernel());
    }

    /**
     * A worker container of the same image: a console command in its own process.
     */
    public function worker(string ...$arguments): ConsoleProcess
    {
        return ConsoleProcess::start($this->project, ...$arguments);
    }

    /**
     * A second platform node: another kernel of the same image on the same database.
     */
    public function otherNode(): self
    {
        return new self($this->project, $this->project->kernel());
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return string the output of the command; a command that fails is an exception
     */
    public function console(array $input): string
    {
        $application = new Application($this->kernel);
        $application->setAutoExit(false);
        $application->setCatchExceptions(false);
        $tester = new ApplicationTester($application);
        if ($tester->run($input) !== 0) {
            throw new RuntimeException('The command failed: ' . $tester->getDisplay());
        }

        return $tester->getDisplay();
    }

    /**
     * The operator creates a client with the console command.
     *
     * @return Certificate the certificate of the new client
     */
    public function client(string $id, string ...$scopes): Certificate
    {
        $certificate = Certificate::selfSigned($id);
        $this->console([
            'command' => 'client:create',
            'client-id' => $id,
            'certificate' => $certificate->file,
            '--scope' => $scopes,
        ]);

        return $certificate;
    }

    /**
     * The operator creates the client of a merchant module: a client that is linked to a plugin name.
     */
    public function pluginClient(string $id, string $pluginName, string ...$scopes): Certificate
    {
        $certificate = Certificate::selfSigned($id);
        $this->console([
            'command' => 'client:create',
            'client-id' => $id,
            'certificate' => $certificate->file,
            '--scope' => $scopes,
            '--plugin' => $pluginName,
        ]);

        return $certificate;
    }

    /**
     * @return string an access token of the client, with all its scopes or with the requested ones
     */
    public function token(string $clientId, Certificate $certificate, ?string $scope = null): string
    {
        $response = $this->requestToken($clientId, $certificate, $scope);
        $token = json_decode((string) $response->getContent(), true);
        if (!is_array($token) || !is_string($token['access_token'] ?? null)) {
            throw new RuntimeException('No token: ' . $response->getContent());
        }

        return $token['access_token'];
    }

    public function requestToken(string $clientId, ?Certificate $certificate, ?string $scope = null): Response
    {
        $form = ['grant_type' => 'client_credentials', 'client_id' => $clientId];
        $form += $scope === null ? [] : ['scope' => $scope];

        $server = self::server($certificate, null);

        return $this->handle(Request::create('/v1/oauth/token', 'POST', $form, [], [], $server));
    }

    /**
     * @param array<array-key, mixed>|string|null $body an array is sent as JSON, a string as it is
     * @param array<string, string> $headers
     */
    public function send(
        string $method,
        string $path,
        ?Certificate $certificate = null,
        ?string $token = null,
        array|string|null $body = null,
        array $headers = [],
    ): Response {
        $server = self::server($certificate, $token) + ['CONTENT_TYPE' => 'application/json'];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $content = is_array($body) ? json_encode($body, JSON_THROW_ON_ERROR) : $body;

        return $this->handle(Request::create($path, $method, [], [], [], $server, $content));
    }

    private function handle(Request $request): Response
    {
        $response = $this->kernel->handle($request);
        $this->kernel->terminate($request, $response);

        return $response;
    }

    /**
     * The web server gives the fingerprint of the verified client certificate in a server variable.
     *
     * @return array<string, string>
     */
    private static function server(?Certificate $certificate, ?string $token): array
    {
        $server = $certificate === null ? [] : ['TLS_CLIENT_FINGERPRINT' => $certificate->fingerprint];

        return $server + ($token === null ? [] : ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
    }
}
