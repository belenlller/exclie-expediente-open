{{-- Google Analytics 4 (conditional on GA4_MEASUREMENT_ID in .env) --}}
@if(config('services.ga4.measurement_id'))
<script async src="https://www.googletagmanager.com/gtag/js?id={{ config('services.ga4.measurement_id') }}"></script>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', '{{ config('services.ga4.measurement_id') }}');
</script>
@endif

{{-- Microsoft Clarity (conditional on CLARITY_PROJECT_ID in .env) --}}
@if(config('services.clarity.project_id'))
<script type="text/javascript" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
  (function(c,l,a,r,i,t,y){
    c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
    t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
    y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
  })(window,document,"clarity","script","{{ config('services.clarity.project_id') }}");
</script>
@endif
