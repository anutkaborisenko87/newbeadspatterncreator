import {useEffect, useId, useRef, useState} from 'react';
import {Link} from '@inertiajs/react';
import '../../css/popular-cards.css';

const fallbackCover = '/images/sitelogo.png';

export default function PopularCardsCarousel({items = [], title, linkLabel, linkUrl, defaults, containImages = false}) {
    const headingId = useId();
    const track = useRef(null);
    const [edges, setEdges] = useState({start: true, end: true});
    const hasItems = items.length > 0;

    useEffect(() => {
        const list = track.current;
        if (!list) return;

        const updateEdges = () => setEdges({
            start: list.scrollLeft <= 1,
            end: list.scrollLeft + list.clientWidth >= list.scrollWidth - 1,
        });
        const observer = new ResizeObserver(updateEdges);
        observer.observe(list);
        list.addEventListener('scroll', updateEdges, {passive: true});
        updateEdges();

        return () => {
            observer.disconnect();
            list.removeEventListener('scroll', updateEdges);
        };
    }, [items.length]);

    function move(direction) {
        const list = track.current;
        const firstCard = list.firstElementChild;
        const gap = parseFloat(getComputedStyle(list).columnGap);
        list.scrollBy({left: direction * (firstCard.getBoundingClientRect().width + gap)});
    }

    const customUrl = linkUrl?.trim();
    const sectionUrl = /^(?:\/(?![/\\])|https?:\/\/[^/\\])/i.test(customUrl ?? '') && !/\s|\\/.test(customUrl)
        ? customUrl
        : defaults.url;

    return <div className="popular-cards homepage-main-sections w-5/6 mx-auto" role="region" aria-labelledby={headingId}>
        <div className="popular-cards-header">
            <h2 id={headingId}>{title?.trim() || defaults.title}</h2>
            <a href={sectionUrl}>{linkLabel?.trim() || defaults.linkLabel}</a>
            {hasItems && !(edges.start && edges.end) && <div className="popular-cards-controls">
                <button type="button" aria-label={defaults.previous} disabled={edges.start} onClick={() => move(-1)}>‹</button>
                <button type="button" aria-label={defaults.next} disabled={edges.end} onClick={() => move(1)}>›</button>
            </div>}
        </div>
        {hasItems && <ul className="popular-cards-track" ref={track}>
            {items.map(item => <li className="popular-cards-card" key={item.id}>
                <img className={`${containImages ? 'popular-cards-contained' : ''} ${item.cover ? '' : 'popular-cards-placeholder'}`} src={item.cover || fallbackCover}
                    onError={event => {
                        if (event.currentTarget.getAttribute('src') === fallbackCover) return;
                        event.currentTarget.classList.add('popular-cards-placeholder');
                        event.currentTarget.src = fallbackCover;
                    }} alt="" loading="lazy"/>
                <div className="popular-cards-content">
                    <h3><Link href={item.url}>{item.title}</Link></h3>
                    {item.intro && <p>{item.intro}</p>}
                    <Link className="popular-cards-author" href={item.author.url}>{item.author.name}</Link>
                </div>
            </li>)}
        </ul>}
    </div>;
}
