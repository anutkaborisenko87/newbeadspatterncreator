import {EditorContent, useEditorState} from '@tiptap/react';
import {useRef} from 'react';

export default function BlogRichText({editor, labels, onImage}) {
    const imageInput = useRef(null);
    const active = useEditorState({
        editor,
        selector: ({editor}) => ({
            heading: [1, 2, 3, 4, 5, 6].find(level => editor?.isActive('heading', {level})) ?? 0,
            bold: editor?.isActive('bold'),
            italic: editor?.isActive('italic'),
            underline: editor?.isActive('underline'),
            bulletList: editor?.isActive('bulletList'),
            orderedList: editor?.isActive('orderedList'),
            blockquote: editor?.isActive('blockquote'),
            link: editor?.isActive('link'),
        }),
    });

    function link() {
        const current = editor.getAttributes('link').href;
        const url = window.prompt(labels.link_url, current ?? 'https://');
        if (url === null) return;
        const chain = editor.chain().focus().extendMarkRange('link');
        if (!url.trim()) {
            chain.unsetLink().run();
        } else if (editor.state.selection.empty && !current) {
            const anchor = document.createElement('a');
            anchor.setAttribute('href', url);
            anchor.textContent = url;
            chain.insertContent(anchor.outerHTML).run();
        } else {
            chain.setLink({href: url}).run();
        }
    }

    const buttons = [
        ['bold', <strong>B</strong>, () => editor.chain().focus().toggleBold().run()],
        ['italic', <em>I</em>, () => editor.chain().focus().toggleItalic().run()],
        ['underline', <u>U</u>, () => editor.chain().focus().toggleUnderline().run()],
        ['bulletList', '☷', () => editor.chain().focus().toggleBulletList().run()],
        ['orderedList', '1.', () => editor.chain().focus().toggleOrderedList().run()],
        ['blockquote', '❝', () => editor.chain().focus().toggleBlockquote().run()],
        ['link', labels.link, link],
        ['image', labels.image, () => imageInput.current.click()],
        ['undo', '↶', () => editor.chain().focus().undo().run()],
        ['redo', '↷', () => editor.chain().focus().redo().run()],
    ];

    return <div className="blog-editor">
        <div className="blog-editor-toolbar" role="group" aria-label={labels.formatting}>
            <select aria-label={labels.heading} value={active?.heading ?? 0} disabled={!editor} onChange={event => {
                const level = Number(event.target.value);
                const chain = editor.chain().focus();
                if (level) chain.setHeading({level}).run();
                else chain.setParagraph().run();
            }}>
                <option value={0}>{labels.paragraph}</option>
                {[1, 2, 3, 4, 5, 6].map(level => <option key={level} value={level}>{labels.heading} {level}</option>)}
            </select>
            {buttons.map(([name, content, action]) => (
                <button key={name} type="button" title={labels[name]} aria-label={labels[name]}
                        aria-pressed={active?.[name]} disabled={!editor}
                        onMouseDown={event => event.preventDefault()} onClick={action}>
                    {content}
                </button>
            ))}
            <input hidden ref={imageInput} type="file" accept="image/png,image/jpeg,image/webp" onChange={event => {
                const image = event.target.files[0];
                event.target.value = '';
                if (image) onImage(image);
            }}/>
        </div>
        <EditorContent editor={editor} className="blog-editor-content"/>
    </div>;
}
