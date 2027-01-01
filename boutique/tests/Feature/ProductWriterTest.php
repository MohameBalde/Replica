<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Models\AiUsage;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\ProductWriter;
use App\Support\AiSettings;
use App\Support\Plans;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

/** « Remplir ma fiche avec l'IA » : le vrai SDK, avec des réponses préparées (aucun appel payant). */
class ProductWriterTest extends TestCase
{
    use RefreshDatabase;

    private User $merchant;

    private Store $store;

    /** @var list<array{request: RequestInterface}> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $file = sys_get_temp_dir().'/ia-'.bin2hex(random_bytes(6)).'.json';
        config(['wanllan.ai.file' => $file, 'wanllan.ai.key' => 'sk-ant-api-essai']);
        $this->beforeApplicationDestroyed(fn () => @unlink($file));

        $this->merchant = User::factory()->create();
        $this->actingAs($this->merchant)->post('/admin/boutique/creer', [
            'name' => 'NimStore', 'slug' => 'nimstore', 'whatsapp_number' => '620000000', 'city' => 'Conakry',
        ]);
        $this->store = Store::firstOrFail();
        $this->store->recordSubscription(Plans::PRO, 1, 100000, 'orange_money');
    }

    private function api(Response|\Throwable ...$answers): void
    {
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(Middleware::history($this->sent));
        $this->app->bind(Client::class, fn () => new Client(apiKey: (string) AiSettings::key(), requestOptions: [
            'transporter' => new GuzzleClient(['handler' => $stack, 'http_errors' => false]), 'maxRetries' => 0,
        ]));
    }

    private function answer(array $fields = [], string $stop = 'end_turn'): Response
    {
        $text = json_encode($fields + [
            'produit_visible' => true, 'nom' => 'Baskets blanches à lacets', 'categorie' => 'Chaussures', 'description' => "Baskets blanches basses.\nFaciles à porter tous les jours.",
            'statut' => 'Nouvelles baskets blanches 👟 Écrivez-moi pour commander.', 'a_completer' => ['Pointures disponibles'],
        ]);

        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6',
            'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'x'], ['type' => 'text', 'text' => $text]],
            'stop_reason' => $stop, 'stop_sequence' => null, 'usage' => ['input_tokens' => 1500, 'output_tokens' => 400],
        ]));
    }

    private function ask(array $data = [])
    {
        return $this->postJson('/admin/produits/ia', $data + ['photos' => [UploadedFile::fake()->image('photo.jpg', 3000, 2000)]]);
    }

    public function test_pro_merchant_gets_texts_to_review_and_nothing_is_saved(): void
    {
        $this->api($this->answer());
        $this->get('/admin/produits/creer')->assertSee('data-ai-box', false);
        $this->ask(['name' => 'baskets', 'category' => 'Chaussures'])->assertOk()->assertExactJson([
            'name' => 'Baskets blanches à lacets', 'category' => 'Chaussures', 'description' => "Baskets blanches basses.\nFaciles à porter tous les jours.",
            'status' => 'Nouvelles baskets blanches 👟 Écrivez-moi pour commander.', 'missing' => ['Pointures disponibles'], 'remaining' => 59,
        ]);
        $this->assertSame(0, Product::count());

        $request = $this->sent[0]['request'];
        $body = json_decode((string) $request->getBody(), true);
        $this->assertSame('claude-opus-5-6', $body['model']);
        $this->assertSame('Bearer sk-ant-api-essai', $request->getHeaderLine('Authorization'));
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));
        $this->assertSame('default', $body['fallbacks']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $this->assertFalse($body['output_config']['format']['schema']['additionalProperties']);
        [$image, $text] = $body['messages'][0]['content'];
        $this->assertSame(['base64', 'image/jpeg'], [$image['source']['type'], $image['source']['media_type']]);
        [$width, $height] = getimagesizefromstring(base64_decode($image['source']['data']));
        $this->assertSame([768, 512], [$width, $height]);
        $this->assertStringContainsString("Nom : baskets\nCatégorie : Chaussures", $text['text']);
        // Rien sur la boutique ni sur le commerçant ne part.
        $this->assertStringNotContainsString('NimStore', (string) $request->getBody());
        $this->assertStringNotContainsString('620000000', (string) $request->getBody());

        $usage = AiUsage::firstOrFail();
        $this->assertSame([1500, 400, true], [$usage->input_tokens, $usage->output_tokens, $usage->counted]);
    }

    public function test_economy_model_is_called_without_the_options_it_refuses(): void
    {
        config(['wanllan.ai.model' => 'claude-haiku-5-5']);
        $this->api($this->answer());
        $this->ask()->assertOk();
        $body = json_decode((string) $this->sent[0]['request']->getBody(), true);
        $this->assertSame('claude-haiku-5-5', $body['model']);
        $this->assertArrayNotHasKey('fallbacks', $body);
        $this->assertArrayNotHasKey('temperature', $body);
    }

    public function test_reads_up_to_three_photos_and_refuses_other_files(): void
    {
        $photo = fn () => UploadedFile::fake()->image('p.jpg', 900, 900);
        $this->api($this->answer());
        $this->ask(['photos' => [$photo(), $photo(), $photo()]])->assertOk();
        $content = json_decode((string) $this->sent[0]['request']->getBody(), true)['messages'][0]['content'];
        $this->assertSame(['image', 'image', 'image', 'text'], array_column($content, 'type'));

        $this->ask(['photos' => [$photo(), $photo(), $photo(), $photo()]])->assertStatus(422);
        $this->postJson('/admin/produits/ia', [])->assertStatus(422)->assertJsonFragment(['Ajoutez d\'abord une photo du produit.']);
        $this->ask(['photos' => [UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')]])->assertStatus(422);
        $this->assertCount(1, $this->sent);
    }

    public function test_category_comes_from_the_store_and_another_version_knows_the_first(): void
    {
        $this->store->categories()->createMany([['name' => 'Sacs & pagnes', 'position' => 1], ['name' => 'CHAUSSURES', 'position' => 2]]);
        $this->api($this->answer(), $this->answer(['categorie' => 'Électronique']));
        $this->ask()->assertOk()->assertJsonFragment(['category' => 'CHAUSSURES']); // l'écriture de la boutique
        $this->ask(['previous' => "Baskets blanches\nDes baskets basses."])->assertOk()->assertJsonFragment(['category' => '']); // pas de catégorie inventée

        $question = fn (int $i) => last(json_decode((string) $this->sent[$i]['request']->getBody(), true)['messages'][0]['content'])['text'];
        $this->assertStringContainsString('Catégories de la boutique : Sacs & pagnes ; CHAUSSURES', $question(0));
        $this->assertStringNotContainsString('Version déjà proposée', $question(0));
        $this->assertStringContainsString("Version déjà proposée, que le commerçant veut changer :\nBaskets blanches\nDes baskets basses.", $question(1));
    }

    public function test_only_the_pro_plan_and_only_when_a_key_is_set(): void
    {
        $this->store->forceFill(['plan' => Plans::MERCHANT])->save();
        $this->store->refresh();
        $this->ask()->assertForbidden();
        $this->get('/admin/produits/creer')->assertSee('Compris dans la formule Pro')->assertDontSee('data-ai-box', false);
        $this->get('/admin/abonnement')->assertSee('Fiches produits écrites avec l\'IA (60 par mois)');
        $this->get('/confidentialite')->assertSee('Anthropic');

        // Sans clé : aucun bouton, aucune promesse.
        config(['wanllan.ai.key' => null]);
        $this->get('/admin/produits/creer')->assertDontSee('avec l\'IA');
        $this->get('/admin/abonnement')->assertDontSee('avec l\'IA');
        $this->get('/confidentialite')->assertDontSee('Anthropic');
        $this->ask()->assertForbidden();
        $this->assertCount(0, $this->sent);
    }

    public function test_monthly_quota_counts_only_useful_answers(): void
    {
        config(['wanllan.ai.monthly_quota' => 2]);
        $this->api($this->answer(['produit_visible' => false, 'nom' => '']), $this->answer(), $this->answer(stop: 'max_tokens'), $this->answer(), $this->answer());
        $this->ask()->assertStatus(422)->assertJsonFragment(['message' => 'Je ne vois pas bien le produit sur cette photo. Essayez une photo plus nette, avec un seul produit.']);
        $this->ask()->assertOk()->assertJsonFragment(['remaining' => 1]);
        $this->ask()->assertStatus(422); // réponse coupée : non comptée
        $this->ask()->assertOk()->assertJsonFragment(['remaining' => 0]);
        $this->ask()->assertStatus(422)->assertJsonFragment(['message' => 'Vous avez utilisé vos 2 fiches du mois. Le compteur repart le 1er.']);
        $this->assertCount(4, $this->sent);

        $this->travelTo(now()->addMonthNoOverflow()->startOfMonth()->addDay());
        $this->assertSame(2, ProductWriter::remaining($this->store));
    }

    public function test_api_errors_stay_friendly_and_do_not_use_the_quota(): void
    {
        $error = fn (int $status, string $type) => new Response($status, ['Content-Type' => 'application/json'],
            json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => 'détail technique']]));
        $this->api($error(401, 'authentication_error'), $error(429, 'rate_limit_error'), $error(529, 'overloaded_error'),
            new ConnectException('timeout', new PsrRequest('POST', '/')), $this->answer(stop: 'refusal'));

        $this->ask()->assertStatus(422)->assertJsonFragment(['message' => 'L\'IA est en pause. Écrivez votre fiche vous-même, ou réessayez plus tard.']);
        $this->ask()->assertStatus(422)->assertJsonFragment(['message' => 'Beaucoup de demandes en ce moment. Réessayez dans une minute.']);
        $this->ask()->assertStatus(422)->assertDontSee('détail technique');
        $this->ask()->assertStatus(422)->assertJsonFragment(['message' => 'L\'IA met trop de temps à répondre. Réessayez.']);
        $this->ask()->assertStatus(422);
        $this->assertSame(60, ProductWriter::remaining($this->store));
        $this->assertCount(5, $this->sent); // aucun nouvel essai automatique
    }

    public function test_the_site_never_waits_on_more_than_two_requests(): void
    {
        $this->api($this->answer());
        $locks = [Cache::lock('ia:1', 90), Cache::lock('ia:2', 90)];
        array_walk($locks, fn ($lock) => $lock->get());
        $this->ask()->assertStatus(422)->assertJsonFragment(['message' => 'Beaucoup de demandes en ce moment. Réessayez dans une minute.']);
        $locks[0]->release();
        $this->ask()->assertOk();
        $this->assertTrue(Cache::lock('ia:1', 1)->get()); // place rendue après la réponse
    }

    public function test_texts_are_cleaned(): void
    {
        $this->api($this->answer(['nom' => " <b>Sac</b>\n en wax ".str_repeat('x', 200), 'description' => '<script>alert(1)</script>Beau sac', 'a_completer' => ['a', '', 'b', 'c', 'd']]));
        $json = $this->ask()->assertOk()->json();
        $this->assertStringStartsWith('Sac en wax x', $json['name']);
        $this->assertLessThanOrEqual(101, mb_strlen($json['name']));
        $this->assertStringNotContainsString('<', $json['description']);
        $this->assertSame(['a', 'b', 'c'], $json['missing']);
    }

    public function test_setup_command_keeps_only_a_key_that_works(): void
    {
        config(['wanllan.ai.key' => null]);
        $this->post('/admin/produits', ['name' => 'Sac', 'price' => '1000', 'photos' => [UploadedFile::fake()->image('a.jpg', 600, 600)]]);
        $question = 'Collez la clé API Anthropic (elle ne s\'affiche pas)';

        $this->artisan('wanllan:ia')->expectsQuestion($question, 'bonjour')->assertFailed();
        $this->assertFalse(AiSettings::enabled());

        $this->api(new Response(401, [], json_encode(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'x']])));
        $this->artisan('wanllan:ia')->expectsQuestion($question, 'sk-ant-api03-fausse')->expectsOutputToContain('elle n\'est pas gardée')->assertFailed();
        $this->assertFalse(AiSettings::enabled());

        $this->api($this->answer());
        $this->artisan('wanllan:ia')->expectsQuestion($question, 'sk-ant-api03-bonne')->expectsOutputToContain('Baskets blanches à lacets')
            ->doesntExpectOutputToContain('sk-ant-api03-bonne')->assertSuccessful();
        $this->assertSame('sk-ant-api03-bonne', AiSettings::key());
        $this->assertSame('0600', substr(sprintf('%o', fileperms(AiSettings::path())), -4));
        $this->assertSame(60, ProductWriter::remaining($this->store)); // l'essai ne prend rien aux boutiques

        $this->api($this->answer());
        $this->artisan('wanllan:ia', ['--modele' => 'economique'])->assertSuccessful();
        $this->assertSame('claude-haiku-5-5', AiSettings::model());
        $this->artisan('wanllan:ia', ['--modele' => 'gratuit'])->assertFailed();

        $this->artisan('wanllan:ia', ['--couper' => true])->assertSuccessful();
        $this->assertFalse(AiSettings::enabled());
    }
}
