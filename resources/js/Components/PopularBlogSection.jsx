import {usePage} from '@inertiajs/react';
import PopularCardsCarousel from './PopularCardsCarousel.jsx';

export default function PopularBlogSection({data}) {
    const {blogLabels, locale} = usePage().props;

    return <PopularCardsCarousel
        items={data.articles}
        title={data.title}
        linkLabel={data.blog_link_label}
        linkUrl={data.blog_url}
        defaults={{
            title: blogLabels.popular_articles,
            linkLabel: blogLabels.index,
            url: locale ? `/${locale}/blog` : '/blog',
            previous: blogLabels.previous_article,
            next: blogLabels.next_article,
        }}
    />;
}
