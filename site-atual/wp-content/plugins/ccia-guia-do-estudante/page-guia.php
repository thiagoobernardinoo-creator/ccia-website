<?php
if (!defined('ABSPATH')) exit;
get_header(); ?>
<main id="conteudo" class="cg-main" tabindex="-1">
<?php while (have_posts()) : the_post(); the_content(); endwhile; ?>
</main>
<?php get_footer(); ?>
