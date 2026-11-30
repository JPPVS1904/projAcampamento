<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        // Mix de produtos com URLs de imagem de exemplo e alguns sem imagem ('')
        $products = [
            [
                'name' => 'Camiseta Comunidade São Miguel',
                'image' => 'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=800&q=80',
                'price' => 59.90,
            ],
            [
                'name' => 'Terço Artesanal São Miguel Arcanjo',
                'image' => 'https://images.unsplash.com/photo-1611591437281-460bfbe1220a?auto=format&fit=crop&w=800&q=80',
                'price' => 35.00,
            ],
            [
                'name' => 'Caneca Quem Como Deus',
                'image' => 'https://images.unsplash.com/photo-1514228742587-6b1558fcca3d?auto=format&fit=crop&w=800&q=80',
                'price' => 39.90,
            ],
            [
                'name' => 'Bíblia Sagrada Edição Pastoral',
                'image' => 'https://images.unsplash.com/photo-1504052434569-70ad5836ab65?auto=format&fit=crop&w=800&q=80',
                'price' => 79.90,
            ],
            [
                'name' => 'Garrafa Térmica Campistas',
                'image' => 'https://images.unsplash.com/photo-1602143407151-7111542de6e8?auto=format&fit=crop&w=800&q=80',
                'price' => 65.00,
            ],
            [
                'name' => 'Boné Bordado São Miguel',
                'image' => 'https://images.unsplash.com/photo-1588850561407-ed78c282e89b?auto=format&fit=crop&w=800&q=80',
                'price' => 49.90,
            ],
            [
                'name' => 'Pulseira Devocional Medalha de São Bento',
                'image' => '', // Testar card de produto sem imagem
                'price' => 18.00,
            ],
            [
                'name' => 'Livro Diário Espiritual do Campista',
                'image' => '', // Testar card de produto sem imagem
                'price' => 42.50,
            ],
        ];

        foreach ($products as $product) {
            Product::create($product);
        }
    }
}
