{{--
    Collection page (concept: src/pages/CategoryPage.tsx).
    Data comes from CategoryController@show. The luxury collection sits on the
    green background; the others on charcoal, as in the concept.
--}}
<x-layouts.app>
    <div @class(['bg-green' => $category->slug === 'luxury', 'bg-charcoal' => $category->slug !== 'luxury'])>
        @include('pages.category.hero')
        @include('pages.category.collection')
    </div>
</x-layouts.app>
