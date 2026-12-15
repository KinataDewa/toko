<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(?string $gambar = null): Product
    {
        $product = Product::create([
            'nama' => 'Gula Pasir',
            'kategori' => 'sembako',
            'satuan_dasar' => 'kg',
            'boleh_desimal' => true,
            'stok' => 0,
            'stok_minimum' => 0,
            'harga_beli' => 12000,
            'aktif' => true,
        ]);

        if ($gambar !== null) {
            $product->gambar = $gambar;
            $product->save();
        }

        $unit = $product->units()->create(['nama' => 'kg', 'isi' => 1]);
        $unit->prices()->create(['min_qty' => 1, 'harga' => 15000]);

        return $product;
    }

    public function test_owner_can_delete_product_without_history_and_cleans_up_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('produk/gula.webp', 'fake-image');

        $owner = User::factory()->create(['role' => User::ROLE_OWNER]);
        $product = $this->makeProduct('produk/gula.webp');

        $this->actingAs($owner)
            ->from(route('products.index'))
            ->delete(route('products.destroy', $product))
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('product_units', ['product_id' => $product->id]);
        Storage::disk('public')->assertMissing('produk/gula.webp');
    }

    public function test_kasir_cannot_delete_product(): void
    {
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);
        $product = $this->makeProduct();

        $this->actingAs($kasir)
            ->delete(route('products.destroy', $product))
            ->assertForbidden();

        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_owner_cannot_delete_product_with_stock_history_but_super_admin_can(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_OWNER]);
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $product = $this->makeProduct();

        StockMovement::create([
            'product_id' => $product->id,
            'user_id' => $owner->id,
            'tipe' => 'masuk',
            'jumlah' => 5,
            'satuan' => 'kg',
            'isi' => 1,
            'qty' => 5,
            'stok_sebelum' => 0,
            'stok_sesudah' => 5,
            'harga_beli' => 12000,
        ]);
        StockLot::create([
            'product_id' => $product->id,
            'harga_beli' => 12000,
            'qty_awal' => 5,
            'qty_sisa' => 5,
        ]);

        // Owner is blocked from deleting product with stock history
        $this->actingAs($owner)
            ->from(route('products.index'))
            ->delete(route('products.destroy', $product))
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('products', ['id' => $product->id]);

        // Super admin can delete it (cleans up stock_lots & stock_movements cleanly)
        $this->actingAs($superAdmin)
            ->from(route('products.index'))
            ->delete(route('products.destroy', $product))
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('stock_lots', ['product_id' => $product->id]);
        $this->assertDatabaseMissing('stock_movements', ['product_id' => $product->id]);
    }

    public function test_product_with_sales_history_cannot_be_deleted_until_sales_are_removed(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $product = $this->makeProduct();

        $sale = Sale::create([
            'invoice' => 'INV-TEST-0001',
            'user_id' => $superAdmin->id,
            'metode_bayar' => 'tunai',
            'total' => 15000,
            'bayar' => 15000,
            'kembalian' => 0,
            'piutang' => 0,
            'status' => 'selesai',
        ]);
        $sale->items()->create([
            'product_id' => $product->id,
            'nama' => $product->nama,
            'satuan' => 'kg',
            'isi' => 1,
            'jumlah' => 1,
            'qty_dasar' => 1,
            'harga' => 15000,
            'harga_beli' => 12000,
            'modal' => 12000,
            'subtotal' => 15000,
        ]);

        $this->actingAs($superAdmin)
            ->from(route('products.index'))
            ->delete(route('products.destroy', $product))
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }
}
