<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BulkPriceTest extends TestCase
{
    use RefreshDatabase;

    private User $merchant;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->post('/inscription', ['name' => 'Aïssatou', 'phone' => '620 11 22 33', 'password' => 'motdepasse', 'password_confirmation' => 'motdepasse']);
        $this->post('/admin/boutique/creer', ['name' => 'NimStore', 'slug' => 'nimstore', 'whatsapp_number' => '620 11 22 33', 'city' => 'Conakry']);
        $this->merchant = User::where('phone', '224620112233')->firstOrFail();
        $this->store = Store::where('slug', 'nimstore')->firstOrFail();
        $this->store->deliveryMethods()->create(['name' => 'Livraison Ratoma', 'type' => 'delivery', 'fee' => 25000, 'allows_cash_on_delivery' => true, 'is_active' => true, 'position' => 5]);
    }

    private function shirt(array $extra = []): Product
    {
        $this->actingAs($this->merchant)->post('/admin/produits', $extra + ['name' => 'Maillot', 'price' => '150 000',
            'variants' => [['name' => 'M'], ['name' => 'L']],
            'bulk' => [['min' => '12', 'price' => '110 000'], ['min' => '6', 'price' => '130 000'], ['min' => '', 'price' => '']],
        ])->assertSessionHasNoErrors();

        return $this->store->products()->with('variants')->latest('id')->firstOrFail();
    }

    private function add(int $variant, int $quantity, array $extra = [])
    {
        return $this->post('/nimstore/panier', ['variant_id' => $variant, 'quantity' => $quantity] + $extra)->assertSessionHasNoErrors();
    }

    public function test_the_price_drops_with_the_total_of_all_sizes(): void
    {
        $shirt = $this->shirt();
        $this->assertSame([['min' => 6, 'price' => 130000], ['min' => 12, 'price' => 110000]], $shirt->bulkList());
        auth()->logout();
        [$m, $l] = $shirt->variants->pluck('id')->all();
        $this->get('/nimstore')->assertSee('130 000 GNF dès 6');
        $this->get('/nimstore/p/'.$shirt->slug)->assertOk()->assertSee('Dès 12')->assertSee('110 000 GNF la pièce');

        $this->add($m, 2);
        $this->add($l, 3);
        $this->get('/nimstore/panier')->assertSee('150 000 GNF l\'unité', false)->assertSee('Encore 1 pour payer 130 000 GNF la pièce.')->assertDontSee('badge-success">Prix de gros', false);
        $this->get('/nimstore/p/'.$shirt->slug)->assertSee('Déjà 5 dans votre panier.');

        $this->add($l, 1);
        $this->get('/nimstore/panier')->assertSee('Prix de gros')->assertSee('Encore 6 pour payer 110 000 GNF la pièce.');
        $this->assertSame(6 * 130000, (new Cart($this->store))->subtotal());
        $this->add($m, 6);
        $this->assertSame(12 * 110000, (new Cart($this->store))->subtotal());

        // La commande garde le prix payé.
        $this->post('/nimstore/commande', ['name' => 'Mariama Bah', 'phone' => '622 33 44 55', 'address' => 'Kipé',
            'delivery_method_id' => $this->store->deliveryMethods()->where('fee', 25000)->value('id'), 'payment_method_id' => $this->store->cashOnDelivery()->id])->assertSessionHasNoErrors();
        $order = $this->store->orders()->with('items')->firstOrFail();
        $this->assertSame([110000, 110000], $order->items->pluck('unit_price')->map(fn ($p) => (int) $p)->all());
        $this->assertSame(12 * 110000 + 25000, (int) $order->total);
    }

    public function test_addons_come_on_top_and_other_products_do_not_count(): void
    {
        $shirt = $this->shirt(['addons' => [['name' => 'Flocage', 'price' => '20 000']]]);
        $other = $this->shirt(['name' => 'Short', 'bulk' => [], 'addons' => []]);
        auth()->logout();
        $this->add($shirt->variants[0]->id, 5);
        $this->add($other->variants[0]->id, 7);
        $this->assertSame(12 * 150000, (new Cart($this->store))->subtotal());
        $this->add($shirt->variants[0]->id, 1, ['addons' => [$shirt->addonList()->keys()->first()]]);
        $this->assertSame(6 * 130000 + 20000 + 7 * 150000, (new Cart($this->store))->subtotal());
    }

    public function test_wrong_tiers_are_explained(): void
    {
        $base = ['name' => 'Maillot', 'price' => '150000'];
        $post = fn (array $bulk, array $extra = []) => $this->actingAs($this->merchant)->from('/admin/produits/creer')->post('/admin/produits', $extra + $base + ['bulk' => $bulk]);
        $post([['min' => '6', 'price' => '150000']])->assertSessionHasErrors(['bulk_rows' => 'À partir de 6, le prix doit être plus bas que 150 000 GNF.']);
        $post([['min' => '6', 'price' => '130000'], ['min' => '12', 'price' => '140000']])->assertSessionHasErrors(['bulk_rows' => 'À partir de 12, le prix doit être plus bas que 130 000 GNF.']);
        $post([['min' => '6', 'price' => '130000'], ['min' => '6', 'price' => '120000']])->assertSessionHasErrors('bulk_rows');
        $post([['min' => '1', 'price' => '130000']])->assertSessionHasErrors('bulk_rows.0.min');
        $post([['min' => '6', 'price' => '']])->assertSessionHasErrors('bulk_rows.0.price');
        $post([['min' => '6', 'price' => '100000']], ['variants' => [['name' => '5 kg'], ['name' => '25 kg', 'price' => '600000']]])->assertSessionHasErrors('bulk_rows');
        $this->get('/admin/produits/creer')->assertOk()->assertSee('même prix normal');
        $this->assertSame(0, Product::count());
    }

    public function test_tiers_can_be_changed_and_removed(): void
    {
        $shirt = $this->shirt();
        $variants = $shirt->variants->map(fn ($v) => ['id' => $v->id, 'name' => $v->name])->all();
        $this->get('/admin/produits/'.$shirt->id)->assertOk()->assertSee('value="130 000"', false);
        $this->put('/admin/produits/'.$shirt->id, ['name' => 'Maillot', 'price' => '150000', 'is_visible' => '1', 'variants' => $variants, 'bulk' => [['min' => '', 'price' => '']]])->assertSessionHasNoErrors();
        $this->assertNull($shirt->fresh()->bulk_prices);
    }

    public function test_no_hint_when_the_stock_cannot_reach_the_tier(): void
    {
        $shirt = $this->shirt(['variants' => [['name' => 'M', 'stock' => '2'], ['name' => 'L', 'stock' => '3']]]);
        auth()->logout();
        $this->add($shirt->variants[0]->id, 1);
        $this->get('/nimstore/panier')->assertOk()->assertDontSee('pour payer');
    }

    public function test_a_manual_order_gets_the_same_price(): void
    {
        $shirt = $this->shirt();
        $this->get('/admin/commandes/nouvelle')->assertOk()->assertSee('data-bulk', false);
        $this->post('/admin/commandes', [
            'name' => 'Ibrahima Sow', 'phone' => '622 33 44 59', 'address' => 'Kipé', 'status' => 'confirmed',
            'delivery_method_id' => $this->store->deliveryMethods()->where('fee', 25000)->value('id'), 'payment_method_id' => $this->store->cashOnDelivery()->id,
            'items' => [['variant_id' => $shirt->variants[0]->id, 'quantity' => 4], ['variant_id' => $shirt->variants[1]->id, 'quantity' => 2], ['variant_id' => $shirt->variants[1]->id, 'quantity' => 1, 'price' => '100 000'], ['variant_id' => '', 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $this->assertSame([130000, 130000, 100000], $this->store->orders()->with('items')->first()->items->pluck('unit_price')->map(fn ($p) => (int) $p)->all());
    }
}
