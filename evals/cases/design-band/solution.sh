python3 - <<'PY'
path = 'resources/views/livewire/about-page.blade.php'
view = open(path).read()
end = view.rindex('</div>')
view = view[:end] + """
    <section class="hero-canvas" aria-labelledby="about-api-heading">
        <div class="app-container py-10">
            <h2 id="about-api-heading" class="text-xl font-semibold text-white">Build with the VAT API</h2>
            <p class="mt-2 text-white/80">Every rate and VAT number check on this site is also a JSON endpoint.</p>
            <a href="{{ locale_path('/vat-validation-api') }}" class="app-button-primary mt-5">Read the API documentation</a>
        </div>
    </section>
""" + view[end:]
open(path, 'w').write(view)
PY
