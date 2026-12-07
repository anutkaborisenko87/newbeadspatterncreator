import {Link, router, useForm, usePage} from '@inertiajs/react';
import {useRef, useState} from 'react';
import {useDispatch} from 'react-redux';
import {openCloseModal} from '@/store/modalSlice.js';

export default function BlogDiscussion({engagement, labels, formatDate}) {
    const dispatch = useDispatch();
    const {user} = usePage().props;
    const [reply, setReply] = useState(null);
    const field = useRef(null);
    const form = useForm({comment: ''});
    const {comments} = engagement;
    const visibleIds = new Set(comments.data.map(comment => comment.id));

    function submit(event) {
        event.preventDefault();
        form.transform(data => ({...data, parent_id: reply?.id ?? null}));
        form.post(engagement.commentUrl, {onSuccess: () => {
            form.reset();
            setReply(null);
        }});
    }

    function block(url, blocked) {
        router.put(url, {blocked}, {preserveScroll: true});
    }

    return <section className="blog-panel blog-discussion galery-item-block-background" aria-labelledby="blog-comments">
        <div className="blog-discussion-header">
            <h2 id="blog-comments">{labels.comments} ({comments.total})</h2>
            {engagement.likeUrl
                ? <button className={'blog-button' + (engagement.liked ? ' blog-button-primary' : '')}
                          type="button" aria-pressed={engagement.liked}
                          onClick={() => router.put(engagement.likeUrl, {liked: !engagement.liked}, {preserveScroll: true})}>
                    <span aria-hidden="true">{engagement.liked ? '♥' : '♡'}</span>&nbsp;
                    <span>{engagement.liked ? labels.unlike : labels.like} ({engagement.likes})</span>
                </button>
                : <span className="blog-meta">{labels.likes} ({engagement.likes})</span>}
        </div>

        {!user && <button className="blog-button" type="button"
            onClick={() => dispatch(openCloseModal({open: true, mode: 'login'}))}>{labels.engagement_login}</button>}
        {engagement.viewerBlocked && <p role="status">{labels.comment_blocked}</p>}
        {engagement.commentUrl && <form className="blog-comment-form" onSubmit={submit}>
            {reply && <div className="blog-actions">
                <span>{labels.reply_to} {reply.name}</span>
                <button className="blog-button" type="button" onClick={() => setReply(null)}>{labels.cancel_reply}</button>
            </div>}
            <label htmlFor="blog-comment-input">{labels.comment_text}</label>
            <textarea required maxLength={4000} rows={3} id="blog-comment-input" ref={field}
                      value={form.data.comment} onChange={event => form.setData('comment', event.target.value)} />
            {form.errors.comment && <p role="alert">{form.errors.comment}</p>}
            <div><button className="blog-button blog-button-primary" disabled={form.processing}>{labels.send_comment}</button></div>
        </form>}

        {engagement.blocked.length > 0 && <details className="blog-blocked">
            <summary>{labels.blocked_commenters} ({engagement.blocked.length})</summary>
            <ul>{engagement.blocked.map(user => <li className="blog-actions" key={user.id}>
                <span>{user.name}</span>
                <button className="blog-button" type="button" onClick={() => block(user.url, false)}>{labels.unblock_commenter}</button>
            </li>)}</ul>
        </details>}

        {comments.data.length === 0 && <p>{labels.comments_empty}</p>}
        <ol className="blog-comment-list">
            {comments.data.map(comment => <li key={comment.id} id={'blog-comment-' + comment.id} className="blog-comment">
                <div className="blog-actions">
                    <strong>{comment.name}</strong>
                    <time className="blog-meta" dateTime={comment.date}>{formatDate(comment.date)}</time>
                </div>
                {comment.parent && <p className="blog-comment-parent">
                    {labels.reply_to} {visibleIds.has(comment.parent.id)
                        ? <a href={'#blog-comment-' + comment.parent.id}>{comment.parent.name}</a>
                        : comment.parent.name}
                </p>}
                <p className="blog-comment-text">{comment.text}</p>
                {(engagement.commentUrl || comment.blockUrl) && <div className="blog-actions">
                    {engagement.commentUrl && <button className="blog-button" type="button" onClick={() => {
                        setReply(comment);
                        field.current?.focus();
                    }}>{labels.reply}</button>}
                    {comment.blockUrl && <button className="blog-button" type="button"
                        onClick={() => block(comment.blockUrl, true)}>{labels.block_commenter}</button>}
                </div>}
            </li>)}
        </ol>
        {(comments.prev_page_url || comments.next_page_url) && <div className="blog-actions pagination-controls">
            {comments.prev_page_url && <Link className="blog-button" href={comments.prev_page_url + '#blog-comments'}>{labels.previous}</Link>}
            {comments.next_page_url && <Link className="blog-button" href={comments.next_page_url + '#blog-comments'}>{labels.next}</Link>}
        </div>}
    </section>;
}
