<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Assistant\AssistantAuthorization;
use App\Assistant\Tool\ProposeQuestions;
use App\Entity\AssistantClient;
use App\Entity\QuestionProposal;
use App\Entity\User;
use App\Exam\SubjectMapper;
use App\Repository\AssistantAccessRepository;
use App\Repository\ExamRepository;
use App\Repository\QuestionProposalRepository;
use App\Tests\Support\LoggedInClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Un assistant IA de bout en bout : il se présente, l'enseignant accepte, il lit et propose, l'enseignant relit.
 */
final class AssistantTest extends WebTestCase
{
    use LoggedInClientTrait;

    private const string CALLBACK = 'https://claude.ai/api/mcp/auth_callback';
    private const string VERIFIER = 'verificateur-de-test-assez-long-pour-la-norme-1234567890';
    private const array QUESTION = ['enonce' => 'Capitale de la France ?', 'type' => 'reponse_unique', 'reponses' => [['texte' => 'Paris', 'juste' => true], ['texte' => 'Lyon', 'juste' => false]]];

    public function testDiscoveryLeadsFromTheServerToTheEndpoints(): void
    {
        $client = static::createClient();
        $client->request('POST', '/mcp', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        self::assertResponseStatusCodeSame(401);
        $challenge = (string) $client->getResponse()->headers->get('WWW-Authenticate');
        self::assertStringContainsString('resource_metadata="http://localhost/.well-known/oauth-protected-resource/mcp"', $challenge);
        self::assertStringNotContainsString('error=', $challenge);

        $client->request('GET', '/.well-known/oauth-protected-resource/mcp');
        $resource = $this->json($client);
        self::assertSame('http://localhost/mcp', $resource['resource']);
        self::assertSame(['http://localhost'], $resource['authorization_servers']);

        $client->request('GET', '/.well-known/oauth-authorization-server');
        $server = $this->json($client);
        self::assertSame('http://localhost', $server['issuer']);
        self::assertSame(['S256'], $server['code_challenge_methods_supported']);
        self::assertSame('http://localhost/oauth/enregistrer', $server['registration_endpoint']);
    }

    public function testRegistrationRefusesUnsafeReturnAddresses(): void
    {
        $client = static::createClient();
        foreach ([[], ['http://exemple.fr/cb'], ['javascript:alert(1)'], 'https://exemple.fr', array_fill(0, 11, self::CALLBACK)] as $uris) {
            $client->jsonRequest('POST', '/oauth/enregistrer', ['client_name' => 'Claude', 'redirect_uris' => $uris]);
            self::assertResponseStatusCodeSame(400);
            self::assertSame('invalid_redirect_uri', $this->json($client)['error']);
        }
    }

    public function testRegistrationIsLimitedPerAddress(): void
    {
        $client = static::createClient(server: ['REMOTE_ADDR' => '203.0.113.'.random_int(1, 254)]);
        $limiter = static::getContainer()->get('limiter.assistant_registration');
        $limiter->create((string) $client->getServerParameter('REMOTE_ADDR'))->consume(100);

        $client->jsonRequest('POST', '/oauth/enregistrer', ['redirect_uris' => [self::CALLBACK]]);
        self::assertResponseStatusCodeSame(429);
    }

    public function testVisitorLogsInBeforeAnswering(): void
    {
        $client = static::createClient();
        $client->request('GET', $this->authorizeUrl($this->register($client)));
        self::assertResponseRedirects('/connexion');
    }

    /** @return iterable<string, array{array<string, ?string>}> */
    public static function invalidDemands(): iterable
    {
        yield 'assistant inconnu' => [['client_id' => 'inconnu']];
        yield 'autre adresse de retour' => [['redirect_uri' => 'https://exemple.fr/vol']];
        yield 'sans PKCE' => [['code_challenge' => null]];
        yield 'PKCE en clair' => [['code_challenge_method' => 'plain']];
        yield 'autre serveur' => [['resource' => 'https://exemple.fr/mcp']];
        yield 'autre réponse' => [['response_type' => 'token']];
    }

    /** @param array<string, ?string> $change */
    #[DataProvider('invalidDemands')]
    public function testInvalidDemandIsExplainedAndNeverRedirects(array $change): void
    {
        $client = self::createLoggedInClient();
        $client->request('GET', $this->authorizeUrl($this->register($client), $change));

        self::assertResponseStatusCodeSame(400);
        self::assertFalse($client->getResponse()->isRedirection());
        self::assertSelectorTextContains('h1', 'pas valable');
        self::assertCount(0, $client->getCrawler()->filter('meta[http-equiv="refresh"]'));
    }

    public function testConsentShowsWhereTheDemandComesFrom(): void
    {
        $client = self::createLoggedInClient();
        $id = $this->register($client, '<b>Claude</b>');
        $client->request('GET', $this->authorizeUrl($id));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', '<b>Claude</b>');
        self::assertSelectorTextContains('.identity', 'claude.ai');
        self::assertSelectorCount(1, 'h1');
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
    }

    public function testRefusalReturnsNoCode(): void
    {
        $client = self::createLoggedInClient();
        $query = $this->answer($client, $this->register($client), 'Refuser');

        self::assertSame(['error' => 'access_denied', 'iss' => 'http://localhost', 'state' => 'etat&1'], $query);
    }

    public function testApprovalWithoutTokenIsNotAccepted(): void
    {
        $client = self::createLoggedInClient();
        $client->request('POST', $this->authorizeUrl($this->register($client)), ['decision' => 'oui', '_token' => 'faux']);

        self::assertSelectorExists('.alert--error');
        self::assertCount(0, $client->getCrawler()->filter('meta[http-equiv="refresh"]'));
    }

    public function testCodeNeedsItsProofAndWorksOnce(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $id = $this->register($client);
        $code = $this->answer($client, $id)['code'];
        $exchange = ['grant_type' => 'authorization_code', 'client_id' => $id, 'code' => $code, 'redirect_uri' => self::CALLBACK, 'code_verifier' => self::VERIFIER];

        foreach ([['code_verifier' => 'autre'], ['redirect_uri' => 'https://claude.ai/'], ['client_id' => $this->register($client)], ['code' => 'autre']] as $change) {
            self::assertSame('invalid_grant', $this->token($client, $change + $exchange)['error']);
        }
        self::assertSame('invalid_target', $this->token($client, ['resource' => 'https://exemple.fr'] + $exchange)['error']);

        $tokens = $this->token($client, ['resource' => 'http://localhost/mcp'] + $exchange);
        self::assertSame('Bearer', $tokens['token_type']);
        self::assertSame(3600, $tokens['expires_in']);
        self::assertSame(200, $this->rpc($client, $tokens['access_token'], 'tools/list'));

        // Code rejoué : quelqu'un l'a volé, l'accès entier est retiré
        self::assertSame('invalid_grant', $this->token($client, $exchange)['error']);
        self::assertSame(401, $this->rpc($client, $tokens['access_token'], 'tools/list'));
        self::assertSame([], static::getContainer()->get(AssistantAccessRepository::class)->activeOf($teacher));
    }

    public function testExpiredCodeIsRefused(): void
    {
        $client = self::createLoggedInClient();
        $id = $this->register($client);
        $code = $this->answer($client, $id)['code'];
        $this->sql('UPDATE assistant_access SET code_expires_at = :past WHERE code_hash = :hash', ['past' => '2020-01-01', 'hash' => hash('sha256', $code)]);

        self::assertSame('invalid_grant', $this->token($client, ['grant_type' => 'authorization_code', 'client_id' => $id, 'code' => $code, 'redirect_uri' => self::CALLBACK, 'code_verifier' => self::VERIFIER])['error']);
    }

    public function testRenewalRotatesAndDetectsACopiedToken(): void
    {
        $client = self::createLoggedInClient();
        $first = $this->connect($client, $id);
        $renew = fn (string $token): array => $this->token($client, ['grant_type' => 'refresh_token', 'client_id' => $id, 'refresh_token' => $token]);

        $second = $renew($first['refresh_token']);
        self::assertNotSame($first['refresh_token'], $second['refresh_token']);
        // Réponse perdue en route : le même jeton sert encore un instant
        self::assertArrayHasKey('access_token', $renew($first['refresh_token']));
        // Un jeton d'accès ne renouvelle rien, et inversement
        self::assertSame('invalid_grant', $renew($second['access_token'])['error']);
        self::assertSame(401, $this->rpc($client, $second['refresh_token'], 'tools/list'));

        $this->sql('UPDATE assistant_token SET renewed_at = :past WHERE hash = :hash', ['past' => '2020-01-01', 'hash' => hash('sha256', $first['refresh_token'])]);
        self::assertSame('invalid_grant', $renew($first['refresh_token'])['error']);
        self::assertSame('invalid_grant', $renew($second['refresh_token'])['error']);
        self::assertSame(401, $this->rpc($client, $second['access_token'], 'tools/list'));
    }

    public function testExpiredTokenAndSuspendedAccountAreRefused(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $tokens = $this->connect($client, $id);

        $this->sql('UPDATE app_user SET suspended_at = now(), suspension_reason = :r WHERE id = :id', ['r' => 'test', 'id' => $teacher->getId()]);
        self::assertSame(401, $this->rpc($client, $tokens['access_token'], 'tools/list'));
        self::assertSame('invalid_grant', $this->token($client, ['grant_type' => 'refresh_token', 'client_id' => $id, 'refresh_token' => $tokens['refresh_token']])['error']);

        $this->sql('UPDATE app_user SET suspended_at = NULL WHERE id = :id', ['id' => $teacher->getId()]);
        self::assertSame(200, $this->rpc($client, $tokens['access_token'], 'tools/list'));
        $this->sql('UPDATE assistant_token SET expires_at = :past WHERE hash = :hash', ['past' => '2020-01-01', 'hash' => hash('sha256', $tokens['access_token'])]);
        self::assertSame(401, $this->rpc($client, $tokens['access_token'], 'tools/list'));
    }

    public function testSessionAloneDoesNotOpenTheServerAndATokenOpensNothingElse(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $tokens = $this->connect($client);
        self::assertSame(401, $this->rpc($client, null, 'tools/list'));
        $lastLogin = $teacher->getLastLoginAt();

        $client->getCookieJar()->clear();
        $client->request('GET', '/epreuves', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token']]);
        self::assertResponseRedirects('/connexion');
        self::assertSame(200, $this->rpc($client, $tokens['access_token'], 'tools/list'));
        $after = static::getContainer()->get(EntityManagerInterface::class)->find(User::class, $teacher->getId());
        self::assertEquals($lastLogin, $after?->getLastLoginAt());
    }

    /** @return iterable<string, array{string}> */
    public static function protocolVersions(): iterable
    {
        yield 'Le Chat' => ['2025-06-18'];
        yield 'novembre 2025' => ['2025-11-25'];
    }

    #[DataProvider('protocolVersions')]
    public function testHandshakeListsTheTools(string $version): void
    {
        $client = self::createLoggedInClient();
        $token = $this->connect($client)['access_token'];

        self::assertSame(200, $this->rpc($client, $token, 'initialize', ['protocolVersion' => $version, 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'test', 'version' => '1']]));
        $result = $this->rpcResult($client);
        self::assertSame($version, $result['protocolVersion']);
        self::assertSame('Tickly', $result['serverInfo']['name']);
        self::assertStringContainsString('proposer_questions', $result['instructions']);

        $this->rpc($client, $token, 'tools/list', version: $version);
        $tools = $this->rpcResult($client)['tools'];
        self::assertSame(['lister_epreuves', 'lire_sujet', 'creer_epreuve', 'proposer_questions'], array_column($tools, 'name'));
        foreach ($tools as $tool) {
            self::assertFalse($tool['annotations']['destructiveHint']);
        }
    }

    public function testStatelessProtocolOf2026IsServed(): void
    {
        $client = self::createLoggedInClient();
        $token = $this->connect($client)['access_token'];
        $meta = ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => new \stdClass(), 'io.modelcontextprotocol/clientInfo' => ['name' => 'test', 'version' => '1']];

        self::assertSame(200, $this->rpc($client, $token, 'server/discover', ['_meta' => $meta], '2026-07-28'));
        self::assertContains('2026-07-28', $this->rpcResult($client)['supportedVersions']);
        self::assertSame(200, $this->rpc($client, $token, 'tools/call', ['_meta' => $meta, 'name' => 'lister_epreuves', 'arguments' => new \stdClass()], '2026-07-28'));
        self::assertSame(0, $this->rpcResult($client)['structuredContent']['total']);
    }

    public function testAssistantReadsItsTeachersSubjectsOnly(): void
    {
        $client = self::createLoggedInClient(withDemo: true);
        $token = $this->connect($client)['access_token'];

        $list = $this->call($client, $token, 'lister_epreuves', ['recherche' => 'dérivation']);
        self::assertSame(['derivation'], array_column($list['epreuves'], 'epreuve'));
        $subject = $this->call($client, $token, 'lire_sujet', ['epreuve' => 'derivation']);
        self::assertStringContainsString('## Partie A', $subject['sujet']);
        self::assertStringContainsString('placeholder', $this->call($client, $token, 'lire_sujet', ['epreuve' => 'r101'])['propositions_a_relire']);

        // Rien sur les élèves, même pour une épreuve corrigée
        self::assertStringNotContainsString('22134', (string) $client->getResponse()->getContent());
        self::assertStringNotContainsString('22134', json_encode([$list, $subject], \JSON_THROW_ON_ERROR));

        $other = $this->connectAs($client, self::createTeacher('M. Autre'));
        self::assertSame(0, $this->call($client, $other, 'lister_epreuves')['total']);
        self::assertStringContainsString('Aucune épreuve', $this->callError($client, $other, 'lire_sujet', ['epreuve' => 'derivation']));
        self::assertStringContainsString('Aucune épreuve', $this->callError($client, $other, 'proposer_questions', ['epreuve' => 'derivation', 'questions' => [self::QUESTION]]));
    }

    public function testProposalEntersTheSubjectOnlyAfterReview(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $token = $this->connect($client)['access_token'];

        $exam = $this->call($client, $token, 'creer_epreuve', ['titre' => 'Voters Symfony', 'date' => '2027-01-15']);
        self::assertSame('voters-symfony', $exam['epreuve']);
        self::assertStringContainsString('Question 2 : l\'énoncé est vide', $this->callError($client, $token, 'proposer_questions', ['epreuve' => 'voters-symfony', 'questions' => [self::QUESTION, ['enonce' => ''] + self::QUESTION]]));

        $proposed = $this->call($client, $token, 'proposer_questions', [
            'epreuve' => 'voters-symfony',
            'questions' => [self::QUESTION, ['enonce' => 'Seconde question ?'] + self::QUESTION, ['enonce' => 'Troisième <script>'] + self::QUESTION],
            'remarque' => 'Chapitre 2 <img src=x>',
        ]);
        self::assertSame(3, $proposed['questions_proposees']);
        self::assertSame(0, $this->questionCount($teacher, 'voters-symfony'));

        $client->loginUser($teacher);
        $client->request('GET', '/epreuves');
        self::assertSelectorTextContains('main', 'Relire 3 questions proposées');
        $client->request('GET', '/epreuves/voters-symfony/questions');
        self::assertSelectorTextContains('.alert', '3 questions proposées par Claude');

        $crawler = $client->request('GET', $proposed['adresse_de_relecture']);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('h1'));
        self::assertCount(0, $crawler->filter('main img, main script'));
        self::assertCount(3, $crawler->filter('input[name="garder[]"][checked]'));

        // Tout décoché : rien n'est ajouté ni effacé
        $form = $crawler->selectButton('Ajouter les questions cochées')->form();
        $client->request('POST', $form->getUri(), ['_token' => $form->getPhpValues()['_token']]);
        self::assertResponseStatusCodeSame(422);

        $client->request('POST', $form->getUri(), ['_token' => $form->getPhpValues()['_token'], 'garder' => ['0', '2']]);
        self::assertResponseRedirects('/epreuves/voters-symfony/questions');
        self::assertSame(2, $this->questionCount($teacher, 'voters-symfony'));

        // Lien rouvert ou double clic : retour au sujet, sans rien ajouter
        $client->request('POST', $form->getUri(), ['_token' => $form->getPhpValues()['_token'], 'garder' => ['0', '2']]);
        self::assertResponseRedirects('/epreuves/voters-symfony/questions');
        self::assertSame(2, $this->questionCount($teacher, 'voters-symfony'));
    }

    public function testProposalCanBeDismissedByItsOwnerOnly(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $proposal = $this->demoProposal($teacher);
        $url = '/epreuves/r101/propositions/'.$proposal->getId();

        $client->loginUser(self::createTeacher('M. Autre'));
        $client->request('GET', $url);
        self::assertResponseStatusCodeSame(404);
        $client->request('POST', $url.'/ecarter');
        self::assertResponseStatusCodeSame(404);

        $client->loginUser($teacher);
        $before = $this->questionCount($teacher, 'r101');
        $client->request('GET', $url);
        $client->submitForm('Écarter la proposition');
        self::assertResponseRedirects('/epreuves/r101/questions');
        self::assertSame($before, $this->questionCount($teacher, 'r101'));
        self::assertSame(0, static::getContainer()->get(QuestionProposalRepository::class)->countOfOwner($teacher));
    }

    public function testLockedExamTakesNoQuestion(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $proposal = $this->demoProposal($teacher);
        $url = '/epreuves/r101/propositions/'.$proposal->getId();
        $form = $client->request('GET', $url)->selectButton('Ajouter les questions cochées')->form();
        $this->sql('UPDATE exam SET copies_generated_at = now() WHERE id = :id', ['id' => $proposal->getExam()->getId()]);
        $before = $this->questionCount($teacher, 'r101');

        $client->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertSame($before, $this->questionCount($teacher, 'r101'));

        $token = $this->connect($client)['access_token'];
        self::assertStringContainsString('verrouillé', $this->callError($client, $token, 'proposer_questions', ['epreuve' => 'r101', 'questions' => [self::QUESTION]]));
    }

    public function testPendingProposalsAreLimited(): void
    {
        $client = self::createLoggedInClient(withDemo: true, teacher: $teacher);
        $token = $this->connect($client)['access_token'];
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $exam = static::getContainer()->get(ExamRepository::class)->findOneBy(['owner' => $teacher->getId(), 'slug' => 'thermo']);
        self::assertNotNull($exam);
        for ($i = 0; $i < ProposeQuestions::MAX_PENDING; ++$i) {
            $entityManager->persist(new QuestionProposal($exam, 'Claude', []));
        }
        $entityManager->flush();

        self::assertStringContainsString('attendent déjà', $this->callError($client, $token, 'proposer_questions', ['epreuve' => 'thermo', 'questions' => [self::QUESTION]]));
    }

    public function testTeacherRemovesAnAccess(): void
    {
        $client = self::createLoggedInClient(teacher: $teacher);
        $token = $this->connect($client)['access_token'];
        $access = static::getContainer()->get(AssistantAccessRepository::class)->activeOf($teacher)[0];

        // Un autre enseignant n'y peut rien
        $client->loginUser(self::createTeacher('M. Autre'));
        $client->request('GET', '/compte/assistants');
        $client->request('POST', '/compte/assistants/'.$access->getId().'/retirer');
        self::assertSame(200, $this->rpc($client, $token, 'tools/list'));

        $client->loginUser($teacher);
        $client->request('GET', '/compte/assistants');
        self::assertSelectorTextContains('main table', 'Claude');
        $client->submitForm('Retirer l\'accès de Claude');
        self::assertResponseRedirects('/compte/assistants');
        self::assertSame(401, $this->rpc($client, $token, 'tools/list'));
    }

    public function testNightlyPurgeForgetsUnusedDemandsOnly(): void
    {
        $client = self::createLoggedInClient();
        $token = $this->connect($client)['access_token'];
        $unused = $this->register($client);
        $this->sql('UPDATE assistant_client SET created_at = :past', ['past' => '2020-01-01']);
        static::getContainer()->get(AssistantAuthorization::class)->purge();

        self::assertSame(200, $this->rpc($client, $token, 'tools/list'));
        self::assertNull(static::getContainer()->get(EntityManagerInterface::class)->getRepository(AssistantClient::class)->findOneBy(['identifier' => $unused]));
    }

    private function register(KernelBrowser $client, string $name = 'Claude'): string
    {
        $client->jsonRequest('POST', '/oauth/enregistrer', ['client_name' => $name, 'redirect_uris' => [self::CALLBACK], 'token_endpoint_auth_method' => 'none']);
        self::assertResponseStatusCodeSame(201);

        return $this->json($client)['client_id'];
    }

    /** @param array<string, ?string> $change */
    private function authorizeUrl(string $clientId, array $change = []): string
    {
        return '/oauth/autoriser?'.http_build_query($change + [
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => self::CALLBACK,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'state' => 'etat&1',
            'scope' => 'sujets offline_access',
            'resource' => 'http://localhost/mcp',
        ]);
    }

    /** @return array<string, string> paramètres rendus à l'assistant */
    private function answer(KernelBrowser $client, string $clientId, string $button = 'Autoriser'): array
    {
        $client->request('GET', $this->authorizeUrl($clientId));
        $crawler = $client->submitForm($button);
        self::assertResponseIsSuccessful();
        $url = (string) preg_replace('/^0;url=/', '', (string) $crawler->filter('meta[http-equiv="refresh"]')->attr('content'));
        self::assertStringStartsWith(self::CALLBACK.'?', $url);
        self::assertSame($url, $crawler->filter('main a.btn--primary')->attr('href'));
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        /* @var array<string, string> */
        return $query;
    }

    /**
     * @param-out string $clientId
     *
     * @return array<string, mixed>
     */
    private function connect(KernelBrowser $client, ?string &$clientId = null): array
    {
        $clientId = $this->register($client);
        $code = $this->answer($client, $clientId)['code'];

        return $this->token($client, ['grant_type' => 'authorization_code', 'client_id' => $clientId, 'code' => $code, 'redirect_uri' => self::CALLBACK, 'code_verifier' => self::VERIFIER]);
    }

    private function connectAs(KernelBrowser $client, User $user): string
    {
        $client->loginUser($user);

        return $this->connect($client)['access_token'];
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return array<string, mixed>
     */
    private function token(KernelBrowser $client, array $parameters): array
    {
        $client->request('POST', '/oauth/jeton', $parameters);

        return $this->json($client);
    }

    /** @param array<string, mixed> $params */
    private function rpc(KernelBrowser $client, ?string $token, string $method, array $params = [], string $version = '2025-06-18'): int
    {
        $headers = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json, text/event-stream',
            'HTTP_MCP_PROTOCOL_VERSION' => $version,
            'HTTP_MCP_METHOD' => $method,
            'HTTP_ORIGIN' => 'https://claude.ai',
        ] + (isset($params['name']) ? ['HTTP_MCP_NAME' => $params['name']] : []) + (null === $token ? [] : ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        $client->request('POST', '/mcp', server: $headers, content: json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => [] === $params ? new \stdClass() : $params], \JSON_THROW_ON_ERROR));

        return $client->getResponse()->getStatusCode();
    }

    /** @return array<string, mixed> */
    private function rpcResult(KernelBrowser $client): array
    {
        $body = $this->json($client);
        self::assertArrayHasKey('result', $body, (string) $client->getResponse()->getContent());

        return $body['result'];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function call(KernelBrowser $client, string $token, string $tool, array $arguments = []): array
    {
        $this->rpc($client, $token, 'tools/call', ['name' => $tool, 'arguments' => [] === $arguments ? new \stdClass() : $arguments]);
        $result = $this->rpcResult($client);
        self::assertFalse($result['isError'] ?? false, (string) $client->getResponse()->getContent());

        return $result['structuredContent'];
    }

    /** @param array<string, mixed> $arguments */
    private function callError(KernelBrowser $client, string $token, string $tool, array $arguments): string
    {
        $this->rpc($client, $token, 'tools/call', ['name' => $tool, 'arguments' => $arguments]);
        $result = $this->rpcResult($client);
        self::assertTrue($result['isError']);

        return $result['content'][0]['text'];
    }

    private function demoProposal(User $teacher): QuestionProposal
    {
        return static::getContainer()->get(QuestionProposalRepository::class)->ofOwner($teacher)[0];
    }

    private function questionCount(User $teacher, string $slug): int
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $exam = static::getContainer()->get(ExamRepository::class)->findOneBy(['owner' => $teacher->getId(), 'slug' => $slug]);
        self::assertNotNull($exam);

        return \count(array_filter((new SubjectMapper())->toArray($exam), static fn (array $item): bool => 'q' === $item['k']));
    }

    /** @param array<string, mixed> $parameters */
    private function sql(string $sql, array $parameters): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getConnection()->executeStatement($sql, $parameters);
        $entityManager->clear();
    }

    /** @return array<string, mixed> */
    private function json(KernelBrowser $client): array
    {
        return json_decode((string) $client->getResponse()->getContent(), true, 64, \JSON_THROW_ON_ERROR);
    }
}
