import {usePage} from '@inertiajs/react';
import PopularCardsCarousel from './PopularCardsCarousel.jsx';

export default function PopularPatternsSection({data}) {
    const {popularPatternLabels, locale} = usePage().props;

    return <PopularCardsCarousel
        items={data.patterns}
        title={data.title}
        linkLabel={data.gallery_link_label}
        linkUrl={data.gallery_url}
        containImages
        defaults={{
            ...popularPatternLabels,
            url: locale ? `/${locale}/gallery` : '/gallery',
        }}
    />;
}
