const mix = require('laravel-mix');
mix.disableNotifications();
mix.options({
  clearConsole: false,
});

// Enable source maps for everything Mix builds
mix.sourceMaps(true, 'source-map');

// Hash the built files to create a version identifier.  Use the mix() helper in PHP to automatically append the identifier to a path.
mix.version();

// Copy CSS files
mix.css('resources/css/cdash.css', 'public/assets/css/cdash.css');
mix.css('resources/css/colorblind.css', 'public/assets/css/colorblind.css');

mix.css('resources/css/legacy.css', 'public/assets/css/legacy.css');
mix.sass('resources/sass/app.scss', 'public/assets/css/app.css');

// Boilerplate.
mix.js('resources/js/vue/app.js', 'public/assets/js').vue({ runtimeOnly: true });
mix.js('resources/js/angular/legacy.js', 'public/assets/js/legacy.js');

mix.webpackConfig({
  stats: {
    children: true,
  },
  output: {
    chunkFilename: 'assets/js/[contenthash].js',
  },
  optimization: {
    runtimeChunk: false,
  },
});
