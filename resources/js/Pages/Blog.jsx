import {Head, Link, router, useForm, usePage} from '@inertiajs/react';
import {useEffect, useRef, useState} from 'react';
import {useEditor} from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import BlogDiscussion from '@/Components/BlogDiscussion.jsx';
import BlogRichText from '@/Components/BlogRichText.jsx';
import ReportDialog from '@/Components/ReportDialog.jsx';
import '../../css/blog.css';

function BlogReportAction({url, subject, label}) {
    const {reportLabels} = usePage().props;
    const [open, setOpen] = useState(false);
    const [sent, setSent] = useState(false);

    return <>
        {sent ? <span role="status">{reportLabels.sent}</span> :
            <button className="blog-button" type="button" onClick={() => setOpen(true)}>{label}</button>}
        {open && <ReportDialog subject={subject} url={url} labels={reportLabels}
            onClose={() => setOpen(false)} onSent={() => {
                setOpen(false);
                setSent(true);
            }}/>}
    </>;
}

function AuthorLinks({author, labels, showName = true}) {
    return <div className="blog-actions">
        {showName && <Link href={author.url}>{author.name}</Link>}
        <Link className="blog-button" href={author.gallery}>{labels.gallery}</Link>
        {author.subscription && <button className="blog-button blog-button-primary" type="button" onClick={() => router.put(author.subscription.url,
            {following: !author.subscription.following}, {preserveScroll: true})}>
            {author.subscription.following ? labels.unfollow : labels.follow}
        </button>}
    </div>;
}

function ArticleForm({form, labels}) {
    const imageFiles = useRef(new Map());
    const coverInput = useRef(null);
    const [coverPreview, setCoverPreview] = useState(null);
    const formData = useForm({
        title: form.article?.title ?? '',
        intro: form.article?.intro ?? '',
        cover: null,
        remove_cover: false,
        subscribers_only: form.article ? Number(form.article.subscribers_only) : '',
        pattern_id: form.article?.pattern_id ?? '',
        allow_download: form.article?.allow_download ?? false,
        allow_copy: form.article?.allow_copy ?? false,
    });
    const editor = useEditor({
        extensions: [StarterKit.configure({link: {openOnClick: false}}), Image],
        content: form.article?.body ?? '',
        editorProps: {attributes: {
            id: 'blog-body', role: 'textbox', 'aria-multiline': 'true', 'aria-labelledby': 'blog-body-label',
        }},
    });

    useEffect(() => () => {
        for (const url of imageFiles.current.keys()) URL.revokeObjectURL(url);
    }, []);

    useEffect(() => {
        if (!formData.data.cover) {
            setCoverPreview(null);
            return;
        }
        const url = URL.createObjectURL(formData.data.cover);
        setCoverPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [formData.data.cover]);

    function addImage(image) {
        const html = editor.getHTML();
        const imageCount = [...imageFiles.current.keys()].filter(url => html.includes(url)).length;
        if (image.size > 2 * 1024 * 1024 || imageCount >= 4) {
            formData.setError('images', labels.image_limit);
            return;
        }
        const url = URL.createObjectURL(image);
        imageFiles.current.set(url, {key: crypto.randomUUID(), image});
        formData.clearErrors('images');
        editor.chain().focus().setImage({src: url, alt: image.name}).run();
    }

    function submit(event) {
        event.preventDefault();
        if (!editor || editor.isEmpty) {
            formData.setError('body', labels.body_required);
            editor?.commands.focus();
            return;
        }

        let body = editor.getHTML();
        const images = {};
        for (const [url, {key, image}] of imageFiles.current) {
            const src = 'src="' + url + '"';
            if (body.includes(src)) {
                body = body.replaceAll(src, 'src="/blog-inline/' + key + '"');
                images[key] = image;
            }
        }
        formData.clearErrors('body');
        formData.transform(data => ({
            ...data, body, images, body_format: 'html',
            allow_download: Boolean(data.pattern_id) && data.allow_download,
            allow_copy: Boolean(data.pattern_id) && data.allow_copy,
        }));
        formData.post(form.url, {forceFormData: true});
    }

    const cover = coverPreview ?? (formData.data.remove_cover ? null : form.article?.cover);

    return <form className="blog-form blog-panel galery-item-block-background" onSubmit={submit}>
        <label>{labels.title}
            <input required maxLength={255} value={formData.data.title} onChange={event => formData.setData('title', event.target.value)}/>
        </label>
        <label>{labels.intro}
            <textarea rows={3} maxLength={500} value={formData.data.intro} onChange={event => formData.setData('intro', event.target.value)}/>
        </label>
        <div className="blog-cover-field">
            <span id="blog-cover-label">{labels.cover}</span>
            {cover && <img className="blog-cover" src={cover} alt={labels.cover}/>}
            <div className="blog-actions">
                <button className="blog-button" type="button" onClick={() => coverInput.current.click()}>{cover ? labels.replace_cover : labels.add_cover}</button>
                {cover && <button className="blog-button" type="button" onClick={() => {
                    formData.setData(data => ({...data, cover: null, remove_cover: Boolean(form.article?.cover)}));
                }}>{labels.remove_cover}</button>}
            </div>
            <input hidden ref={coverInput} type="file" aria-labelledby="blog-cover-label" accept="image/png,image/jpeg,image/webp" onChange={event => {
                const file = event.target.files[0];
                event.target.value = '';
                if (!file) return;
                if (file.size > 5 * 1024 * 1024) {
                    formData.setError('cover', labels.cover_limit);
                    return;
                }
                formData.clearErrors('cover');
                formData.setData(data => ({...data, cover: file, remove_cover: false}));
            }}/>
        </div>
        <label id="blog-body-label" htmlFor="blog-body">{labels.body}</label>
        <BlogRichText editor={editor} labels={labels} onImage={addImage}/>
        <label>{labels.audience}
            <select required value={formData.data.subscribers_only} onChange={event => formData.setData('subscribers_only', Number(event.target.value))}>
                <option value="" disabled>{labels.choose}</option>
                <option value={0}>{labels.public}</option>
                <option value={1}>{labels.followers}</option>
            </select>
        </label>
        <label>{labels.pattern}
            <select value={formData.data.pattern_id} onChange={event => formData.setData('pattern_id', event.target.value)}>
                <option value="">{labels.no_pattern}</option>
                {form.patterns.map(pattern => <option key={pattern.id} value={pattern.id}>{pattern.title}</option>)}
            </select>
        </label>
        {formData.data.pattern_id && <div className="blog-actions">
            <label><input type="checkbox" checked={formData.data.allow_download}
                          onChange={event => formData.setData('allow_download', event.target.checked)}/> {labels.allow_download}</label>
            <label><input type="checkbox" checked={formData.data.allow_copy}
                          onChange={event => formData.setData('allow_copy', event.target.checked)}/> {labels.allow_copy}</label>
        </div>}
        {Object.values(formData.errors).map((message, index) => <p key={index} role="alert">{message}</p>)}
        <div className="blog-form-submit"><button className="blog-button blog-button-primary" disabled={formData.processing}>{form.article ? labels.save : labels.publish}</button></div>
    </form>;
}

function BlogFilters({filters, labels}) {
    return <form className="blog-filters" role="search" onSubmit={event => {
        event.preventDefault();
        const values = new FormData(event.currentTarget);
        const q = values.get('q').trim();
        const sort = values.get('sort');
        router.get(filters.url, {...(q && {q}), ...(sort !== 'newest' && {sort})});
    }}>
        <label>{labels.search_articles}
            <input type="search" name="q" maxLength={120} defaultValue={filters.q} placeholder={labels.search_hint}/>
        </label>
        <label>{labels.sort_articles}
            <select name="sort" defaultValue={filters.sort}>
                {['newest', 'oldest', 'likes', 'comments'].map(sort => <option key={sort} value={sort}>
                    {labels['sort_' + sort]}
                </option>)}
            </select>
        </label>
        <button className="blog-button blog-button-primary" type="submit">{labels.apply_filters}</button>
        {(filters.q || filters.sort !== 'newest') && <Link className="blog-button" href={filters.url}>{labels.clear_filters}</Link>}
    </form>;
}

export default function Blog({posts, author, article, form, createUrl, myBlogUrl, likedUrl, likedOnly, engagement, filters}) {
    const {blogLabels: labels, locale, current_lang} = usePage().props;
    const dateFormat = new Intl.DateTimeFormat(locale || current_lang?.slug || 'uk', {
        dateStyle: 'medium', timeZone: 'UTC',
    });
    const formatDate = date => dateFormat.format(new Date(date));
    const index = locale ? '/' + locale + '/blog' : '/blog';
    const heading = article?.title ?? (form ? (form.article ? labels.edit : labels.create) : author?.name ?? (likedOnly ? labels.liked_articles : labels.index));

    return <section className={`blog-page my-gallery-width${form || article ? ' blog-page-detail' : ''}`}>
        <Head title={heading}/>
        <header className="blog-header">
            <h1>{heading}</h1>
            <div className="blog-actions">
                {(article || form || author || likedOnly) && <Link className="blog-button" href={index}>{labels.back}</Link>}
                {myBlogUrl && myBlogUrl !== author?.url && <Link className="blog-button" href={myBlogUrl}>{labels.mine}</Link>}
                {likedUrl && !likedOnly && <Link className="blog-button" href={likedUrl}>{labels.liked_articles}</Link>}
                {createUrl && !form && <Link className="blog-button blog-button-primary" href={createUrl}>{labels.create}</Link>}
            </div>
        </header>
        {form && <ArticleForm key={form.url} form={form} labels={labels}/>}
        {author && <div className="blog-author-actions">
            <div className="blog-actions">
                <AuthorLinks author={author} labels={labels} showName={false}/>
                {author.reportUrl && <BlogReportAction key={author.reportUrl} url={author.reportUrl}
                    subject={author.name} label={labels.report_blog}/>}
            </div>
            {author.suspended && <p role="status">{labels.blog_suspended}</p>}
        </div>}
        {article && <article className="blog-panel blog-article galery-item-block-background">
            {article.moderationNotice && <p role="status">{article.moderationNotice}</p>}
            <div className="blog-article-meta">
                <AuthorLinks author={article.author} labels={labels}/>
                <p className="blog-meta"><time dateTime={article.date}>{formatDate(article.date)}</time>
                    {article.subscribersOnly && ' · ' + labels.followers}</p>
                {article.reportUrl && <BlogReportAction key={article.reportUrl} url={article.reportUrl}
                    subject={article.title} label={labels.report_article}/>}
                {article.editUrl && <div className="blog-actions">
                    <Link className="blog-button" href={article.editUrl}>{labels.edit}</Link>
                    <button className="blog-button" type="button" onClick={() => {
                        if (window.confirm(labels.confirm_delete)) router.delete(article.deleteUrl);
                    }}>{labels.delete}</button>
                </div>}
            </div>
            {article.cover && <img className="blog-cover" src={article.cover} alt="" />}
            {article.intro && <p className="blog-intro">{article.intro}</p>}
            <div className="blog-body" dangerouslySetInnerHTML={{__html: article.html}}/>
            {article.pattern && <figure className="blog-pattern">
                <figcaption>{article.pattern.title}</figcaption>
                <a href={article.pattern.preview}><img src={article.pattern.preview} alt={article.pattern.title} loading="lazy"/></a>
                <div className="blog-actions">
                    {article.pattern.download && <a className="blog-button" href={article.pattern.download}>{labels.download}</a>}
                    {article.pattern.copy && <button className="blog-button" type="button" onClick={() => router.post(article.pattern.copy, {}, {preserveScroll: true})}>{labels.copy}</button>}
                </div>
            </figure>}
        </article>}
        {engagement && <BlogDiscussion key={article.url} engagement={engagement} labels={labels} formatDate={formatDate}/>}
        {posts && <div className="blog-list">
            <BlogFilters key={JSON.stringify(filters)} filters={filters} labels={labels}/>
            {posts.data.length === 0 && <p className="blog-panel galery-item-block-background">
                {filters.q ? labels.search_empty : likedOnly ? labels.liked_empty : labels.empty}
            </p>}
            {posts.data.map(post => <article key={post.id} className="blog-card galery-item-block-background">
                {post.cover && <Link className="blog-card-media" href={post.url} tabIndex={-1} aria-hidden="true">
                    <img src={post.cover} alt="" loading="lazy"/>
                </Link>}
                <div className="blog-card-content">
                    <h2>{post.url ? <Link href={post.url}>{post.title}</Link> : post.title}</h2>
                    {!post.url && <p className="blog-meta">{labels.article_hidden}</p>}
                    {post.intro && <p className="blog-intro">{post.intro}</p>}
                    <p className="blog-meta">
                        {author?.url !== post.author.url && <><Link href={post.author.url}>{post.author.name}</Link> · </>}
                        <time dateTime={post.date}>{formatDate(post.date)}</time>
                        {post.subscribersOnly && ' · ' + labels.followers}
                    </p>
                </div>
            </article>)}
            {(posts.prev_page_url || posts.next_page_url) && <div className="blog-actions pagination-controls">
                {posts.prev_page_url && <Link className="blog-button" href={posts.prev_page_url}>{labels.previous}</Link>}
                {posts.next_page_url && <Link className="blog-button" href={posts.next_page_url}>{labels.next}</Link>}
            </div>}
        </div>}
    </section>;
}
