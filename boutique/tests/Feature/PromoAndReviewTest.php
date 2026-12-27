<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PromoCode;
use App\Models\Review;
use App\Models\Store;
use App\Models\User;
use App\Services\OrderPlacer;
use App\Support\Plans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Codes promo (formules Commerçant et Pro) et avis laissés après une commande livrée. */
class PromoAndReviewTest extends TestCase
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
        $this->post('/admin/produits', ['name' => 'Baskets', 'price' => '200 000', 'track_stock' => '1', 'stock' => '20'])->assertSessionHasNoErrors();
        $this->store = Store::firstOrFail();
        $this->store->recordSubscription(Plans::MERCHANT, 1, 50000, 'orange_money');
        auth()->logout();
    }

    private function code(array $attributes = []): PromoCode
    {
        return $this->store->promoCodes()->create($attributes + ['code' => 'TABASKI10', 'type' => 'percent', 'value' => 10]);
    }

    private function addToCart(int $quantity = 1): void
    {
        $this->post('/nimstore/panier', ['variant_id' => $this->store->products()->first()->variants()->first()->id, 'quantity' => $quantity]);
    }

    private function checkout(?string $promo, string $phone = '621000001'): TestResponse
    {
        return $this->from('/nimstore/commande')->post('/nimstore/commande', [
            'name' => 'Aïcha Bah', 'phone' => $phone, 'promo_code' => $promo,
            'delivery_method_id' => $this->store->deliveryMethods()->where('type', 'pickup')->first()->id,
            'payment_method_id' => $this->store->cashOnDelivery()->id,
        ]);
    }

    private function deliveredOrder(string $phone = '621000001'): Order
    {
        $this->addToCart();
        $this->checkout(null, $phone)->assertSessionHasNoErrors();
        $order = Order::latest('id')->firstOrFail();
        $order->update(['status' => 'completed', 'fulfillment_status' => 'fulfilled']);

        return $order;
    }

    public function test_merchant_creates_a_code_and_customers_use_it_from_the_shared_link(): void
    {
        $this->actingAs($this->merchant)->get('/admin/promos')->assertOk()->assertSee('Créer un code');
        $this->post('/admin/promos', ['code' => ' tabaski 10 ', 'type' => 'percent', 'value' => '10', 'once_per_customer' => '1'])->assertSessionHasNoErrors();
        $code = PromoCode::firstOrFail();
        $this->assertSame('TABASKI10', $code->code);
        $this->get('/admin/promos')->assertSee('TABASKI10')->assertSee('En cours')->assertSee(rawurlencode('?promo=TABASKI10'), false);
        auth()->logout();

        $this->get('/nimstore?promo=tabaski10&src=whatsapp')->assertSee('Code TABASKI10')->assertSee('−10 %');
        $this->addToCart(2);
        $this->get('/nimstore/panier')->assertSee('Remise TABASKI10')->assertSee('−40 000 GNF')->assertSee('360 000 GNF');
        $this->get('/nimstore/commande')->assertSee('name="promo_code" value="TABASKI10"', false)->assertSee('"total":360000', false);

        $this->checkout('TABASKI10')->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $this->assertSame([400000, 40000, 360000, 'TABASKI10'], [$order->subtotal, $order->discount, $order->total, $order->promo_code]);
        $this->assertSame(1, $code->fresh()->uses);
        $this->get(route('invoice.show', $order))->assertSee('Remise TABASKI10')->assertSee('360 000 GNF');
        $this->assertStringContainsString('Remise TABASKI10 : −40 000 GNF', rawurldecode($this->get(route('invoice.whatsapp', $order))->headers->get('Location')));

        // Le code ne reste pas pour la commande suivante, et le commerçant voit ce qu'il rapporte.
        $this->get('/nimstore')->assertDontSee('Code TABASKI10');
        $this->actingAs($this->merchant)->get('/admin/promos')->assertSee('Utilisé 1 fois')->assertSee('360 000 GNF');
        $this->get("/admin/commandes/{$order->id}/facture")->assertSee('Remise TABASKI10');
        $csv = $this->get('/admin/commandes/export')->streamedContent();
        $this->assertStringContainsString(';40000;TABASKI10', $csv);
        $this->delete("/admin/promos/{$code->id}")->assertSessionHasErrors('code'); // déjà utilisé : on l'arrête
    }

    public function test_cancelling_gives_the_use_back_and_each_customer_uses_it_once(): void
    {
        $code = $this->code(['max_uses' => 2]);
        $this->addToCart();
        $this->checkout('TABASKI10')->assertSessionHasNoErrors();

        // Même numéro : refusé, le total est recalculé sans la remise, rien n'est commandé ni décompté.
        $this->addToCart();
        $this->post('/nimstore/promo', ['promo' => 'TABASKI10']);
        $this->checkout('TABASKI10')->assertSessionHasErrors('cart');
        $this->assertSame(1, Order::count());
        $this->assertSame(1, $code->fresh()->uses);
        $this->get('/nimstore/commande')->assertDontSee('Remise TABASKI10');

        app(OrderPlacer::class)->cancel(Order::firstOrFail());
        $this->assertSame(0, $code->fresh()->uses);
        $this->post('/nimstore/promo', ['promo' => 'TABASKI10']);
        $this->checkout('TABASKI10')->assertSessionHasNoErrors();

        $this->addToCart();
        $this->checkout('TABASKI10', '621000002')->assertSessionHasNoErrors();
        $this->addToCart();
        $this->checkout('TABASKI10', '621000003')->assertSessionHasErrors('cart'); // 2 utilisations : épuisé
        $this->post('/nimstore/promo', ['promo' => 'TABASKI10'])->assertSessionHasErrors('promo');
    }

    public function test_minimum_dates_and_unknown_codes(): void
    {
        $this->code(['code' => 'MOINS50', 'type' => 'amount', 'value' => 50000, 'min_order' => 300000]);
        $this->code(['code' => 'VIEUX', 'expires_on' => '2020-01-01']);
        $this->code(['code' => 'STOP', 'is_active' => false]);
        $this->addToCart();

        foreach (['INCONNU', 'VIEUX', 'STOP', 'MOINS50', str_repeat('A', 30)] as $bad) {
            $this->post('/nimstore/promo', ['promo' => $bad])->assertSessionHasErrors('promo');
        }
        $this->get('/nimstore?promo=VIEUX')->assertDontSee('Code VIEUX');

        // Lien partagé avec un minimum : le panier dit ce qu'il manque, puis la remise arrive.
        $this->get('/nimstore?promo=MOINS50')->assertSee('dès 300 000 GNF');
        $this->get('/nimstore/panier')->assertSee('à partir de 300 000 GNF')->assertDontSee('Remise MOINS50');
        $this->get('/nimstore/commande')->assertSee('name="promo_code" value=""', false);
        $this->addToCart();
        $this->get('/nimstore/panier')->assertSee('−50 000 GNF')->assertSee('350 000 GNF');
        $this->post('/nimstore/promo', ['promo' => '']); // Retirer
        $this->get('/nimstore/panier')->assertDontSee('Remise MOINS50');
    }

    public function test_code_rules_for_the_merchant(): void
    {
        $this->actingAs($this->merchant);
        $post = fn (array $data) => $this->post('/admin/promos', $data + ['code' => 'NOEL', 'type' => 'percent', 'value' => '10']);
        $post(['code' => 'AB'])->assertSessionHasErrors('code');
        $post(['code' => 'NOËL!'])->assertSessionHasErrors('code');
        $post(['value' => '95'])->assertSessionHasErrors('value');
        $post(['type' => 'amount', 'value' => '50 000'])->assertSessionHasErrors('min_order');
        $post(['type' => 'amount', 'value' => '50 000', 'min_order' => '50 000'])->assertSessionHasErrors('min_order');
        $post(['expires_on' => '2020-01-01'])->assertSessionHasErrors('expires_on');
        $this->assertSame(0, PromoCode::count());

        $post(['type' => 'amount', 'value' => '50 000', 'min_order' => '300 000', 'max_uses' => '5'])->assertSessionHasNoErrors();
        $post([])->assertSessionHasErrors('code'); // déjà pris dans cette boutique
        $code = PromoCode::firstOrFail();
        $this->assertFalse($code->once_per_customer);
        $this->post("/admin/promos/{$code->id}/activer");
        $this->assertFalse($code->fresh()->is_active);

        // Une autre boutique ne touche pas à ce code, et peut choisir le même nom.
        $other = User::factory()->create();
        $store = new Store(['name' => 'B', 'slug' => 'b-shop', 'whatsapp_number' => '224621111111']);
        $store->user()->associate($other)->save();
        $this->actingAs($other)->post("/admin/promos/{$code->id}/activer")->assertNotFound();
        $this->delete("/admin/promos/{$code->id}")->assertNotFound();
        $this->post('/admin/promos', ['code' => 'NOEL', 'type' => 'percent', 'value' => '5'])->assertForbidden(); // formule Découverte
        $this->get('/admin/promos')->assertSee('formule Commerçant')->assertDontSee('Créer un code');

        $this->actingAs($this->merchant)->delete("/admin/promos/{$code->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, PromoCode::count());
    }

    public function test_codes_pause_when_the_plan_ends(): void
    {
        $this->code();
        $this->addToCart();
        $this->post('/nimstore/promo', ['promo' => 'TABASKI10'])->assertSessionHasNoErrors();
        $this->travel(40)->days();
        $this->store->refresh();
        $this->get('/nimstore/panier')->assertDontSee('Code promo');
        $this->addToCart();
        $this->checkout('TABASKI10')->assertSessionHasErrors('cart');
        $this->assertSame(0, Order::count());
    }

    public function test_only_a_delivered_customer_order_can_be_reviewed(): void
    {
        $this->addToCart();
        $this->checkout(null);
        $order = Order::firstOrFail();
        $this->get(route('invoice.show', $order))->assertDontSee('votre avis ?');
        $this->post(route('invoice.review', $order), ['rating' => 5])->assertForbidden();

        $order->update(['status' => 'completed']);
        $this->get(route('invoice.show', $order))->assertSee('votre avis ?')->assertSee('Aïcha B.')
            ->assertSee('Merci pour votre commande !')->assertDontSee('Dernière étape')->assertDontSee('Envoyer ma commande sur WhatsApp');
        $this->post(route('invoice.review', $order), ['rating' => 6])->assertSessionHasErrors('rating');
        $this->post(route('invoice.review', $order), ['rating' => 4, 'comment' => 'Bonne qualité <b>top</b>'])->assertSessionHasNoErrors();
        $this->post(route('invoice.review', $order), ['rating' => 5, 'comment' => 'Très bonne qualité <b>top</b>']); // corrigé, pas doublé
        $this->assertSame(1, Review::count());

        $this->get('/nimstore')->assertSee('5,0')->assertSee('(1 avis)');
        $this->get('/nimstore/avis')->assertOk()->assertSee('Aïcha B.')->assertSee('Baskets')->assertSee('&lt;b&gt;top', false)->assertDontSee('Aïcha Bah')->assertDontSee('621 00 00 01');

        // Le commerçant ne note pas sa boutique ; une commande qu'il a saisie non plus.
        $this->actingAs($this->merchant)->post(route('invoice.review', $order), ['rating' => 5])->assertForbidden();
        auth()->logout();
        $order->update(['source' => Order::MANUAL]);
        $this->post(route('invoice.review', $order), ['rating' => 5])->assertForbidden();
    }

    public function test_merchant_replies_and_hides_a_comment_but_the_rating_still_counts(): void
    {
        $bad = $this->deliveredOrder();
        $this->post(route('invoice.review', $bad), ['rating' => 2, 'comment' => 'Mot déplacé']);
        $good = $this->deliveredOrder('621000002');
        $this->post(route('invoice.review', $good), ['rating' => 5]);
        $review = Review::where('order_id', $bad->id)->firstOrFail();

        $this->actingAs($this->merchant)->get('/admin/avis')->assertSee('3,5')->assertSee('Mot déplacé');
        $this->get("/admin/commandes/{$bad->id}")->assertSee('Avis du client');
        $this->put("/admin/avis/{$review->id}/reponse", ['reply' => 'Désolés, on vous rappelle.'])->assertSessionHasNoErrors();
        $this->post("/admin/avis/{$review->id}/commentaire");
        auth()->logout();

        $this->get('/nimstore/avis')->assertSee('3,5')->assertSee('2 avis')->assertSee('Commentaire masqué par la boutique')->assertDontSee('Mot déplacé')->assertSee('Désolés, on vous rappelle.');
        // Le client modifie son texte : il reste masqué tant que le commerçant ne le montre pas.
        $this->post(route('invoice.review', $bad), ['rating' => 1, 'comment' => 'Autre mot déplacé']);
        $this->get('/nimstore/avis')->assertDontSee('Autre mot déplacé')->assertSee('3,0');

        $other = User::factory()->create();
        (new Store(['name' => 'B', 'slug' => 'b-shop', 'whatsapp_number' => '224621111111']))->user()->associate($other)->save();
        $this->actingAs($other)->put("/admin/avis/{$review->id}/reponse", ['reply' => 'x'])->assertNotFound();
        $this->post("/admin/avis/{$review->id}/commentaire")->assertNotFound();
    }

    public function test_signature_never_shows_the_full_name(): void
    {
        $this->assertSame('Aïcha B.', Review::signature('Aïcha  Bah'));
        $this->assertSame('Mamadou', Review::signature('Mamadou'));
        $this->assertSame('Client', Review::signature(''));
        $this->assertLessThanOrEqual(60, mb_strlen(Review::signature(str_repeat('é', 120).' Bah')));
    }
}
