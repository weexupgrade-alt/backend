<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateShopifyTokensTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('shopify_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->comment('用户 id');
            $table->string('shop_url', 255)->comment('shop url');
            $table->text('access_token')->comment('shopify access token');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('shopify_tokens');
    }
}
