<div class="space-y-4 text-sm">
    @foreach (\App\Payments\EmailDefaults::tagHelp() as $group => $tags)
        <div>
            <p class="mb-1 font-semibold">{{ $group }}</p>
            <dl class="grid gap-x-4 gap-y-1 sm:grid-cols-[14rem_1fr]">
                @foreach ($tags as $tag => $what)
                    <dt><code class="rounded bg-gray-100 px-1 py-0.5 dark:bg-white/10">{{ $tag }}</code></dt>
                    <dd class="text-gray-600 dark:text-gray-400">{{ $what }}</dd>
                @endforeach
            </dl>
        </div>
    @endforeach
</div>
