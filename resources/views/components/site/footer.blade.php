@php
    $repositoryUrl = config('llumo.repository_url');
    $cloudUrl = config('llumo.cloud_url');

    // The sections live on the home page: from any other page, their links have to go back there.
    $homeUrl = request()->routeIs('home') ? '' : route('home');

    $footerColumns = [
        [
            'title' => __('Product'),
            'links' => [
                ['key' => 'night', 'label' => __('A night at the house'), 'href' => $homeUrl.'#noite'],
                ['key' => 'how-to-use', 'label' => __('How to use'), 'href' => $homeUrl.'#como-usar'],
                ['key' => 'roadmap', 'label' => __('Roadmap'), 'href' => $homeUrl.'#roadmap'],
                ['key' => 'cloud', 'label' => __('llumo cloud'), 'href' => $cloudUrl],
            ],
        ],
        [
            'title' => __('Project'),
            'links' => [
                ['key' => 'repository', 'label' => __('Repository'), 'href' => $repositoryUrl],
                ['key' => 'releases', 'label' => __('Versions'), 'href' => $repositoryUrl.'/releases'],
                ['key' => 'installation', 'label' => __('Installation'), 'href' => $repositoryUrl.'#instalação'],
                ['key' => 'license', 'label' => __('MIT license'), 'href' => $repositoryUrl.'/blob/main/LICENSE'],
                ...(config('llumo.support_page') ? [['key' => 'support', 'label' => __('Support llumo'), 'href' => route('support')]] : []),
            ],
        ],
        [
            'title' => __('Community'),
            'links' => [
                ['key' => 'discussions', 'label' => __('Discussions'), 'href' => $repositoryUrl.'/discussions'],
                ['key' => 'issues', 'label' => __('Issues'), 'href' => $repositoryUrl.'/issues'],
                ['key' => 'contributing', 'label' => __('How to contribute'), 'href' => $repositoryUrl.'/blob/main/CONTRIBUTING.md'],
                ['key' => 'conduct', 'label' => __('Code of conduct'), 'href' => $repositoryUrl.'/blob/main/CODE_OF_CONDUCT.md'],
                ['key' => 'security', 'label' => __('Report a vulnerability'), 'href' => $repositoryUrl.'/security/advisories/new'],
            ],
        ],
    ];
@endphp

<footer class="dark bg-blue-700 text-white">
    <div class="site-container pt-16 pb-8">
        <div class="grid grid-cols-[repeat(auto-fit,minmax(min(12.5rem,100%),1fr))] gap-x-12 gap-y-10">
            <div class="max-w-105">
                <x-site.brand />
                <p class="mt-4 text-pretty">{{ __('Management for Spiritist centers: free, in the cloud or on your server, and made with care.') }}</p>
            </div>

            @foreach ($footerColumns as $column)
                <nav aria-label="{{ $column['title'] }}">
                    <h3 class="text-sm font-semibold">{{ $column['title'] }}</h3>
                    <ul class="mt-3 flex flex-col gap-2 text-sm text-blue-50">
                        @foreach ($column['links'] as $link)
                            <li><a href="{{ $link['href'] }}" class="underline-offset-4 hover:underline" data-test="footer-link-{{ $link['key'] }}">{{ $link['label'] }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endforeach
        </div>

        <div class="mt-12 flex flex-wrap justify-between gap-x-8 gap-y-2 border-t border-white/20 pt-5 text-sm text-blue-50">
            <p>{{ __('lumo: light, in Esperanto.') }}</p>
            <a href="{{ $repositoryUrl }}/blob/main/README.en.md" lang="en" class="underline-offset-4 hover:underline" data-test="footer-link-english">Read about llumo in English</a>
        </div>
    </div>
</footer>
