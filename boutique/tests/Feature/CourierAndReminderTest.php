<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\PushNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/** Fiche course du livreur (lien privé) et relance des commandes jamais envoyées sur WhatsApp. */
class CourierAndReminderTest extends TestCase
{
    use RefreshDatabase;

    private User $merchant;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->merchant = User::factory()->create();
        $this->actingAs($this->merchant)->post('/admin/boutique/creer', [
            'name' => 'NimStore', 'slug' => 'nimstore', 'whatsapp_number' => '620000000', 'city' => 'Conakry',
        ]);
        $this->post('/admin/produits', ['name' => 'Baskets', 'price' => '200 000'])->assertSessionHasNoErrors();
        $this->store = Store::firstOrFail();
        auth()->logout();
    }

    private function order(string $address = 'Kipé, derrière la pharmacie'): Order
    {
        $this->post('/nimstore/panier', ['variant_id' => $this->store->products()->first()->variants()->first()->id]);
        $this->post('/nimstore/commande', [
            'name' => 'Aïcha Bah', 'phone' => '621 00 00 01', 'address' => $address,
            'delivery_method_id' => $this->store->deliveryMethods()->where('type', '!=', 'pickup')->firstOrFail()->id,
            'payment_method_id' => $this->store->cashOnDelivery()->id,
        ])->assertSessionHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    /** Le commerçant envoie la fiche ; retourne [adresse de la fiche, texte WhatsApp]. */
    private function send(Order $order, array $data = []): array
    {
        $location = $this->actingAs($this->merchant)->post("/admin/commandes/{$order->id}/livreur", $data)->headers->get('Location');
        auth()->logout();
        $this->assertStringStartsWith('https://wa.me/?text=', $location);

        return [route('courier.show', $order->fresh()->courier_token), rawurldecode($location)];
    }

    public function test_courier_gets_everything_to_deliver_without_an_account(): void
    {
        $order = $this->order();
        $total = gnf($order->total);
        [$url, $text] = $this->send($order);

        foreach (['Course #1001', 'Aïcha Bah', '+224 621 00 00 01', 'Kipé, derrière la pharmacie', 'À encaisser : '.$total, $url] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        $this->assertSame('out_for_delivery', $order->fresh()->fulfillment_status);

        $page = $this->get($url)->assertOk()->assertSee('Aïcha Bah')->assertSee($total)->assertSee('tel:+224621000001', false)->assertSee('Baskets');
        $page->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringNotContainsString($order->public_token, $page->getContent());
    }

    public function test_delivered_closes_the_link_and_leaves_the_money_to_the_merchant(): void
    {
        $this->instance(PushNotifier::class, $push = Mockery::mock(PushNotifier::class));
        $push->shouldReceive('newOrder')->once();
        $push->shouldReceive('delivered')->once();
        $order = $this->order();
        [$url] = $this->send($order);

        $this->post($url.'/livre')->assertRedirect($url);
        $this->post($url.'/livre'); // deuxième appui : rien de plus
        $order->refresh();
        $this->assertSame('fulfilled', $order->fulfillment_status);
        $this->assertSame('unpaid', $order->payment_status);
        $this->get($url)->assertSee('Livraison enregistrée')->assertSee('Remettez')->assertDontSee('Aïcha Bah')->assertDontSee('621 00 00 01')->assertDontSee('Kipé');

        $this->actingAs($this->merchant)->get("/admin/commandes/{$order->id}")
            ->assertSee('Livrée par le livreur')->assertSee('Il doit vous remettre')->assertSee('J\'ai reçu l\'argent', false);
        $this->patch("/admin/commandes/{$order->id}/statuts", ['status' => 'completed', 'payment_status' => 'paid', 'fulfillment_status' => 'fulfilled'])->assertSessionHasNoErrors();
        $this->get("/admin/commandes/{$order->id}")->assertDontSee('Il doit vous remettre');
    }

    public function test_courier_reports_a_refusal_and_the_merchant_can_ask_for_payment_first(): void
    {
        $this->instance(PushNotifier::class, $push = Mockery::mock(PushNotifier::class));
        $push->shouldReceive('newOrder')->once();
        $push->shouldReceive('deliveryIssue')->once();
        $order = $this->order();
        [$url] = $this->send($order);

        $this->from($url)->post($url.'/probleme', ['issue' => 'autre'])->assertSessionHasErrors('issue');
        $this->from($url)->post($url.'/probleme', ['issue' => 'refused'])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('Colis refusé par le client')->assertSee('J\'ai livré', false);

        $this->actingAs($this->merchant)->get("/admin/commandes/{$order->id}")->assertSee('Colis refusé par le client')->assertSee('ce client paie d\'abord', false);
        $this->post("/admin/clients/{$order->customer_id}/paiement-livraison");
        $this->assertTrue($order->customer->fresh()->cash_on_delivery_blocked);
        $this->get("/admin/commandes/{$order->id}")->assertDontSee('ce client paie d\'abord', false);
    }

    public function test_link_expires_changes_with_the_courier_and_stops_when_cancelled(): void
    {
        $order = $this->order();
        [$old] = $this->send($order);
        [$same] = $this->send($order);
        $this->assertSame($old, $same);

        [$new] = $this->send($order, ['new' => '1']);
        $this->assertNotSame($old, $new);
        $this->get($old)->assertNotFound();

        $this->travel(Order::COURIER_DAYS + 1)->days();
        $this->get($new)->assertSee('plus valable')->assertDontSee('Aïcha Bah');
        $this->post($new.'/livre');
        $this->assertNull($order->fresh()->delivered_at);

        $this->send($order); // renvoyée : le même lien remarche
        $this->get($new)->assertSee('Aïcha Bah');
        $this->actingAs($this->merchant)->post("/admin/commandes/{$order->id}/annuler");
        auth()->logout();
        $this->get($new)->assertSee('annulée')->assertDontSee('Aïcha Bah');
        $this->get('/course/'.str_repeat('a', 32))->assertNotFound();
    }

    public function test_money_line_follows_the_payment(): void
    {
        $order = $this->order();
        [$url] = $this->send($order);
        $order->update(['payment_status' => 'paid']);
        $this->get($url)->assertSee('rien à encaisser');
        $order->update(['payment_status' => 'partially_paid']);
        $this->get($url)->assertSee('appelez la boutique avant de livrer');
        $this->assertNull($order->fresh()->amountToCollect());
        $this->actingAs($this->merchant)->get("/admin/commandes/{$order->id}")->assertSee('avant d\'envoyer le livreur', false);
    }

    public function test_only_the_store_can_send_its_orders_and_only_deliveries(): void
    {
        $order = $this->order();
        $other = User::factory()->create();
        (new Store(['name' => 'B', 'slug' => 'b-shop', 'whatsapp_number' => '224621111111']))->user()->associate($other)->save();
        $this->actingAs($other)->post("/admin/commandes/{$order->id}/livreur")->assertNotFound();
        $this->actingAs($other)->post("/admin/commandes/{$order->id}/relancer")->assertNotFound();

        $order->update(['address' => null]); // retrait en boutique
        $this->actingAs($this->merchant)->post("/admin/commandes/{$order->id}/livreur")->assertSessionHasErrors('order');
        $this->get("/admin/commandes/{$order->id}")->assertDontSee('Envoyer la course au livreur');
        $this->assertNull($order->fresh()->courier_token);
        $this->post('/admin/boutique/creer', ['name' => 'Course', 'slug' => 'course', 'whatsapp_number' => '620000000', 'city' => 'Conakry']);
        $this->assertDatabaseMissing('stores', ['slug' => 'course']);
    }

    public function test_long_answers_keep_the_whatsapp_link_short_and_a_shared_position_opens(): void
    {
        $order = $this->order(str_repeat('é', 250));
        $order->update(['answers' => array_fill(0, 3, ['q' => str_repeat('ê', 60), 'a' => str_repeat('à', 200)])]);
        $location = $this->actingAs($this->merchant)->post("/admin/commandes/{$order->id}/livreur")->headers->get('Location');
        $this->assertLessThan(2200, strlen($location));
        $this->assertStringContainsString('/course/', rawurldecode($location));

        $order->update(['answers' => [['q' => 'Repère', 'a' => 'ici https://maps.app.goo.gl/AbC123 merci']]]);
        $this->assertSame('https://maps.app.goo.gl/AbC123', $order->mapUrl());
        foreach (['https://google.com.pirate.example/maps/x', 'https://pirate.example/?u=maps.app.goo.gl/x', 'javascript:alert(1)'] as $bad) {
            $this->assertNull($order->fill(['answers' => [['q' => 'Repère', 'a' => $bad]]])->mapUrl());
        }
    }

    public function test_unsent_order_is_listed_then_reminded_once(): void
    {
        $order = $this->order();
        $sent = $this->order();
        $this->get(route('invoice.whatsapp', $sent));

        $this->actingAs($this->merchant)->get('/admin')->assertSee('client à relancer');
        $this->get('/admin/commandes?paiement=relancer')->assertSee('Sélectionner la commande #1001')->assertDontSee('Sélectionner la commande #1002');
        $this->get("/admin/commandes/{$order->id}")->assertSee('Relancer le client');
        $this->get("/admin/commandes/{$sent->id}")->assertDontSee('Relancer le client');

        $location = $this->post("/admin/commandes/{$order->id}/relancer")->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/224621000001?text=', $location);
        $this->assertStringContainsString('Vous avez choisi Baskets', rawurldecode($location));
        $this->assertNotNull($order->fresh()->reminded_at);

        $this->get('/admin')->assertDontSee('client à relancer');
        $this->get('/admin/commandes?paiement=relancer')->assertDontSee('Sélectionner la commande #1001');
        $this->get('/admin/commandes')->assertSee('Relancé');
        $this->post("/admin/commandes/{$sent->id}/relancer")->assertSessionHasErrors('order');
    }
}
