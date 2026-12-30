<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\WhatsAppMessage;
use App\Support\DeliverySlots;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliverySlotTest extends TestCase
{
    use RefreshDatabase;

    private User $merchant;

    private Store $store;

    private Product $product;

    private const SETTINGS = [
        'use_slots' => '1', 'days' => ['1', '2', '3', '4', '5', '6'], 'notice' => '2',
        'slots' => [['from' => '14:00', 'to' => '18:00'], ['from' => '09:00', 'to' => '12:00'], ['from' => '', 'to' => '']],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2026-12-30 08:00'); // un mercredi

        $this->post('/inscription', ['name' => 'Aïssatou', 'phone' => '620 11 22 33', 'password' => 'motdepasse', 'password_confirmation' => 'motdepasse']);
        $this->post('/admin/boutique/creer', ['name' => 'NimStore', 'slug' => 'nimstore', 'whatsapp_number' => '620 11 22 33', 'city' => 'Conakry']);
        $this->merchant = User::where('phone', '224620112233')->firstOrFail();
        $this->store = Store::where('slug', 'nimstore')->firstOrFail();
        $this->actingAs($this->merchant)->post('/admin/produits', ['name' => 'Baskets', 'price' => '150000'])->assertSessionHasNoErrors();
        $this->product = $this->store->products()->with('variants')->firstOrFail();
        $this->store->deliveryMethods()->create(['name' => 'Livraison Ratoma', 'type' => 'delivery', 'fee' => 25000, 'allows_cash_on_delivery' => true, 'is_active' => true, 'position' => 5]);
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Africa/Conakry'));
    }

    private function settings(array $data = [])
    {
        return $this->actingAs($this->merchant)->from('/admin/livraison')->put('/admin/livraison/creneaux', $data + self::SETTINGS);
    }

    private function method(string $type = 'delivery')
    {
        return $this->store->deliveryMethods()->where('type', $type)->orderByDesc('position')->firstOrFail();
    }

    private function checkout(array $extra = [])
    {
        auth()->logout();
        $this->post('/nimstore/panier', ['variant_id' => $this->product->variants->first()->id, 'quantity' => 1]);

        return $this->from('/nimstore/commande')->post('/nimstore/commande', $extra + [
            'name' => 'Mariama Bah', 'phone' => '622 33 44 55', 'address' => 'Kipé, près de la pharmacie',
            'delivery_method_id' => $this->method()->id, 'payment_method_id' => $this->store->cashOnDelivery()->id,
        ]);
    }

    private function order(array $extra = []): Order
    {
        $this->checkout($extra)->assertSessionHasNoErrors();

        return $this->store->orders()->latest('id')->firstOrFail();
    }

    public function test_nothing_changes_until_the_merchant_turns_it_on(): void
    {
        $this->post('/nimstore/panier', ['variant_id' => $this->product->variants->first()->id, 'quantity' => 1]);
        $this->get('/nimstore/commande')->assertOk()->assertDontSee('Jour et heure souhaités');
        $order = $this->order();
        $this->assertNull($order->deliver_on);
        $this->assertStringNotContainsString('Pour :', WhatsAppMessage::forOrder($order));
        $this->actingAs($this->merchant)->get('/admin/commandes')->assertDontSee('À livrer aujourd')->assertDontSee('Livraisons à venir');
    }

    public function test_merchant_saves_days_and_slots_in_order(): void
    {
        $this->settings(['slots_required' => '1'])->assertSessionHasNoErrors();
        $this->assertEquals([
            'days' => [1, 2, 3, 4, 5, 6], 'notice' => 2, 'required' => true,
            'slots' => [['from' => '09:00', 'to' => '12:00'], ['from' => '14:00', 'to' => '18:00']],
        ], $this->store->fresh()->delivery_slots);
        $this->get('/admin/livraison')->assertOk()->assertSee('Le client choisit le jour et l\'heure', false);

        $this->settings(['use_slots' => null])->assertSessionHasNoErrors();
        $this->assertNull($this->store->fresh()->delivery_slots);
    }

    public function test_bad_settings_are_refused_with_a_clear_message(): void
    {
        $this->settings(['slots' => [['from' => '12:00', 'to' => '09:00']]])->assertSessionHasErrors(['slots.0' => 'Créneau 1 : l\'heure de fin doit venir après l\'heure de début.']);
        $this->settings(['slots' => [['from' => '09:00', 'to' => '']]])->assertSessionHasErrors('slots.0');
        $this->settings(['slots' => [['from' => '', 'to' => '']]])->assertSessionHasErrors('slots');
        $this->settings(['days' => []])->assertSessionHasErrors('days');
        $this->settings(['days' => ['9']])->assertSessionHasErrors('days.0');
        $this->settings(['notice' => '3'])->assertSessionHasErrors('notice');
        $this->assertNull($this->store->fresh()->delivery_slots);
        // La page se rouvre avec la saisie refusée, sans planter.
        $this->settings(['slots' => [['from' => '12:00', 'to' => '09:00']]]);
        $this->get('/admin/livraison')->assertOk()->assertSee('Créneau 1 :');
        // Fin à minuit acceptée (ex. pendant le ramadan).
        $this->settings(['slots' => [['from' => '20:00', 'to' => '00:00']]])->assertSessionHasNoErrors();
        $this->assertSame('24:00', $this->store->fresh()->delivery_slots['slots'][0]['to']);
    }

    public function test_offered_slots_follow_the_days_and_the_notice(): void
    {
        $config = ['days' => [1, 2, 3, 4, 5, 6], 'slots' => [['from' => '09:00', 'to' => '12:00'], ['from' => '14:00', 'to' => '18:00']], 'notice' => 2, 'required' => false];
        $at = fn (string $t, array $c = []) => (new DeliverySlots($c + $config))->options(CarbonImmutable::parse($t, 'Africa/Conakry'));

        // Mercredi 8 h, délai 2 h : 9 h est trop proche. Le dimanche 3 janvier n'y est pas. Sept jours au plus.
        $options = $at('2026-12-30 08:00');
        $this->assertSame(['2026-12-30|14:00|18:00' => '14 h – 18 h'], $options['Aujourd\'hui, mercredi 30 décembre']);
        $this->assertCount(2, $options['Demain, jeudi 31 décembre']);
        $this->assertArrayHasKey('Vendredi 1er janvier', $options);
        $this->assertArrayNotHasKey('Dimanche 3 janvier', $options);
        $this->assertCount(7, $options);
        // Pile au délai : encore possible ; une minute plus tard, non.
        $this->assertArrayHasKey('Aujourd\'hui, mercredi 30 décembre', $at('2026-12-30 12:00'));
        $this->assertArrayNotHasKey('Aujourd\'hui, mercredi 30 décembre', $at('2026-12-30 12:01'));
        // Un seul jour par semaine et 2 jours de délai : il reste toujours un choix.
        $this->assertNotEmpty($at('2027-01-03 20:00', ['days' => [1], 'notice' => 48]));
        $this->assertSame([], (new DeliverySlots(null))->options(CarbonImmutable::now()));
    }

    public function test_client_choice_reaches_every_screen(): void
    {
        $this->settings();
        auth()->logout();
        $this->post('/nimstore/panier', ['variant_id' => $this->product->variants->first()->id, 'quantity' => 1]);
        $this->get('/nimstore/commande')->assertOk()->assertSee('Jour et heure souhaités')->assertSee('Dès que possible')->assertSee('Demain, jeudi 31 décembre');

        $order = $this->order(['slot' => '2026-12-31|09:00|12:00']);
        $this->assertSame(['2026-12-31', '09:00', '12:00'], [$order->deliver_on, $order->deliver_from, $order->deliver_to]);
        $when = 'jeudi 31 décembre, 9 h – 12 h';
        $this->assertStringContainsString('Pour : *'.$when.'*', WhatsAppMessage::forOrder($order));
        $this->get('/c/'.$order->public_token)->assertOk()->assertSee($when);

        $this->actingAs($this->merchant);
        $this->get('/admin/commandes/'.$order->id)->assertOk()->assertSee($when)->assertSee('Confirmer le jour et l\'heure');
        $this->get('/admin/commandes/'.$order->id.'/facture')->assertOk()->assertSee($when);
        $this->get('/admin/commandes')->assertSee('Demain 9 h – 12 h')->assertSee('Livraisons à venir');
        $this->assertStringContainsString($when, $this->get('/admin/commandes/export')->streamedContent());
        $messages = WhatsAppMessage::toCustomer($order->fresh());
        $this->assertStringContainsString('Livraison prévue : '.$when, $messages['confirm'][1]);
        $this->assertStringContainsString('livraison prévue '.$when, $messages['schedule'][1]);

        $this->post('/admin/commandes/'.$order->id.'/livreur');
        $order->refresh();
        $this->assertStringContainsString('Pour : *'.$when.'*', WhatsAppMessage::forCourier($order));
        $this->get('/course/'.$order->courier_token)->assertOk()->assertSee('Jeudi 31 décembre, 9 h – 12 h');
    }

    public function test_server_refuses_a_missing_past_or_invented_slot(): void
    {
        $this->settings(['slots_required' => '1']);
        $this->checkout()->assertSessionHasErrors(['slot' => 'Choisissez le jour et l\'heure.']);
        foreach (['2026-12-30|09:00|12:00', '2027-01-03|09:00|12:00', '2026-12-31|10:00|11:00', '2027-06-01|09:00|12:00', 'n\'importe quoi'] as $bad) {
            $this->checkout(['slot' => $bad])->assertSessionHasErrors('slot');
        }
        $this->assertSame(0, $this->store->orders()->count());

        // Créneaux coupés pendant que le client remplissait : l'erreur se voit même sans le champ.
        $this->settings(['use_slots' => null]);
        $this->checkout(['slot' => '2026-12-31|09:00|12:00'])->assertSessionHasErrors('cart');
        $this->assertNull($this->order()->deliver_on);
    }

    public function test_a_delivery_method_can_opt_out(): void
    {
        $this->settings(['slots_required' => '1']);
        $m = $this->method();
        $form = ['name' => $m->name, 'type' => 'delivery', 'fee' => '25000', 'allows_cash_on_delivery' => '1', 'is_active' => '1'];
        $this->put('/admin/livraison/'.$m->id, $form)->assertSessionHasNoErrors();
        $this->assertTrue($m->fresh()->allows_slot, 'Sans la case à l\'écran, le réglage ne bouge pas.');
        $this->put('/admin/livraison/'.$m->id, $form + ['slot_shown' => '1'])->assertSessionHasNoErrors();
        $this->assertFalse($m->fresh()->allows_slot);

        // Ce mode ne demande rien, même quand le choix est obligatoire ailleurs.
        $this->assertNull($this->order(['slot' => '2026-12-31|09:00|12:00'])->deliver_on);
        $this->checkout(['delivery_method_id' => $this->method('pickup')->id])->assertSessionHasErrors('slot');
    }

    public function test_merchant_sets_changes_and_removes_the_appointment(): void
    {
        $order = $this->order();
        $url = '/admin/commandes/'.$order->id.'/rendez-vous';
        $this->actingAs($this->merchant)->from('/admin/commandes/'.$order->id);

        $this->patch($url, ['deliver_on' => '2027-01-02', 'deliver_from' => '16:00', 'deliver_to' => '18:00'])->assertSessionHasNoErrors();
        $this->assertSame('samedi 2 janvier, 16 h – 18 h', $order->fresh()->deliveryTime());
        $this->assertSame('Livraison prévue : samedi 2 janvier, 16 h – 18 h', OrderEvent::latest('id')->value('action'));
        $this->patch($url, ['deliver_on' => '2027-01-02', 'deliver_from' => '16:00', 'deliver_to' => '18:00']);
        $this->assertSame(1, $order->events()->count(), 'Rien n\'a changé : rien dans l\'historique.');

        foreach ([['deliver_on' => '2026-12-29'], ['deliver_on' => '2028-05-01'], ['deliver_from' => '10:00'], ['deliver_on' => '2027-01-02', 'deliver_to' => '10:00'],
            ['deliver_on' => '2027-01-02', 'deliver_from' => '12:00', 'deliver_to' => '10:00'], ['deliver_on' => '31/12/2026']] as $bad) {
            $this->patch($url, $bad)->assertSessionHasErrors('deliver_on');
        }
        $this->patch($url, ['deliver_on' => '2027-01-02'])->assertSessionHasNoErrors();
        $this->assertSame('samedi 2 janvier', $order->fresh()->deliveryTime());

        $this->patch($url, ['clear' => '1', 'deliver_on' => '2027-01-02'])->assertSessionHasNoErrors();
        $this->assertNull($order->fresh()->deliver_on);

        $this->post('/admin/commandes/'.$order->id.'/annuler');
        $this->patch($url, ['deliver_on' => '2027-01-02'])->assertSessionHasErrors('order');
        $this->get('/admin/commandes/'.$order->id)->assertOk()->assertDontSee('Fixer le jour');
    }

    public function test_another_store_cannot_touch_the_appointment(): void
    {
        $order = $this->order();
        $other = User::factory()->create(['phone' => '224629999999']);
        $this->actingAs($other)->post('/admin/boutique/creer', ['name' => 'Autre', 'slug' => 'autre', 'whatsapp_number' => '629 99 99 99', 'city' => 'Labé']);
        $this->patch('/admin/commandes/'.$order->id.'/rendez-vous', ['deliver_on' => '2027-01-02'])->assertNotFound();
        $this->assertNull($order->fresh()->deliver_on);
    }

    public function test_home_and_list_agree_on_what_is_due_today(): void
    {
        $this->settings();
        $today = $this->order(['slot' => '2026-12-30|14:00|18:00']);
        $later = $this->order(['slot' => '2027-01-02|09:00|12:00', 'phone' => '622 33 44 56', 'name' => 'Fatou Camara']);
        $tomorrow = $this->order(['slot' => '2026-12-31|14:00|18:00', 'phone' => '622 33 44 57', 'name' => 'Sékou Keita']);
        $this->order(['phone' => '622 33 44 58', 'name' => 'Sans Date']);

        $this->actingAs($this->merchant);
        $this->get('/admin')->assertOk()->assertSee('commande à livrer aujourd\'hui');
        $this->get('/admin/commandes?paiement=livrer')->assertOk()->assertSee('#'.$today->number)->assertDontSee('#'.$later->number)->assertSee('À livrer aujourd\'hui (1)');
        $this->get('/admin/commandes?paiement=avenir')->assertSeeInOrder(['#'.$tomorrow->number, '#'.$later->number])->assertDontSee('Sans Date');

        // Le lendemain, la commande d'hier est en retard et reste dans la liste du jour.
        $this->at('2026-12-31 08:00');
        $messages = WhatsAppMessage::toCustomer($today->fresh());
        $this->assertSame('Prévenir du retard', $messages['schedule'][0]);
        $this->assertStringNotContainsString('prévue', $messages['confirm'][1]);
        $this->get('/admin/commandes?paiement=livrer')->assertSee('En retard')->assertSee('À livrer aujourd\'hui (2)');
        $this->patch('/admin/commandes/'.$today->id.'/statuts', ['status' => 'confirmed', 'payment_status' => 'paid', 'fulfillment_status' => 'fulfilled']);
        $this->get('/admin/commandes?paiement=livrer')->assertDontSee('En retard')->assertSee('À livrer aujourd\'hui (1)');
        $this->get('/admin')->assertSee('commande à livrer aujourd\'hui')->assertDontSee('commandes à livrer aujourd\'hui');
    }

    public function test_a_manual_order_can_be_scheduled(): void
    {
        $this->actingAs($this->merchant)->get('/admin/commandes/nouvelle')->assertOk()->assertSee('Jour et heure');
        $data = [
            'name' => 'Ibrahima Sow', 'phone' => '622 33 44 59', 'address' => 'Kipé', 'status' => 'confirmed',
            'delivery_method_id' => $this->method()->id, 'payment_method_id' => $this->store->cashOnDelivery()->id,
            'items' => [['variant_id' => $this->product->variants->first()->id, 'quantity' => 1]],
        ];
        $this->post('/admin/commandes', $data + ['deliver_on' => '2026-12-29'])->assertSessionHasErrors('deliver_on');
        $this->post('/admin/commandes', $data + ['deliver_on' => '2026-12-31', 'deliver_from' => '17:00'])->assertSessionHasNoErrors();
        $order = $this->store->orders()->latest('id')->first();
        $this->assertSame('jeudi 31 décembre, à partir de 17 h', $order->deliveryTime());

        // Déjà remise au client : pas de rendez-vous à garder.
        $this->post('/admin/commandes', ['status' => 'completed'] + $data + ['deliver_on' => '2026-12-31'])->assertSessionHasNoErrors();
        $this->assertNull($this->store->orders()->latest('id')->first()->deliver_on);
    }
}
