const { mix } = require("laravel-mix");

/*
 |--------------------------------------------------------------------------
 | Mix Asset Management
 |--------------------------------------------------------------------------
 |
 | Mix provides a clean, fluent API for defining some Webpack build steps
 | for your Laravel application. By default, we are compiling the Sass
 | file for the application as well as bundling up all the JS files.
 |
 */

mix
  .js("resources/assets/js/app.js", "public/js")
  // .js("resources/assets/js/admin.js", "public/js")
  // .js("resources/assets/js/home.js", "public/js")
  .sass("resources/assets/sass/app.scss", "public/css")
  .less("resources/assets/less/admin.less", "public/css")
  .less("resources/assets/less/home.less", "public/css")
  .less("resources/assets/less/print.less", "public/css")
  .copy("resources/assets/img/*.*", "public/img")
  //VENDOR RESOURCES
  .copy("node_modules/jquery-ujs/src/rails.js", "public/js/")
  .copy("node_modules/jquery/dist/jquery.min.js", "public/js/")
  .copy("node_modules/font-awesome/fonts/*.*", "public/fonts/")
  .copy("node_modules/ionicons/dist/fonts/*.*", "public/fonts/")
  // .copy("node_modules/iview/dist/styles/fonts/*.*", "public/fonts/")
  .version();
mix.options({ processCssUrls: false });
mix.disableNotifications();
