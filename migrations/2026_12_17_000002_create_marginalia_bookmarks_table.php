<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

/*
 * A bookmark is one reader keeping one post or lesson. Private, always: there
 * is no public side to a bookmark and nothing about one is ever serialised to
 * anyone but its owner.
 */
return Migration::createTableIfNotExists('marginalia_bookmarks', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('user_id');
    $table->string('source', 40)->default('post');
    $table->unsignedInteger('source_id');

    // Set for post bookmarks only, so deleting the post removes them.
    $table->unsignedInteger('post_id')->nullable();

    $table->timestamp('created_at')->nullable();

    // One bookmark per reader per thing; names left to Laravel (prefixed).
    $table->unique(['user_id', 'source', 'source_id']);
    // Deleting a post finds its bookmarks by this (PostgreSQL and SQLite do
    // not index a foreign key on their own).
    $table->index('post_id');

    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
    $table->foreign('post_id')->references('id')->on('posts')->cascadeOnDelete();
});
