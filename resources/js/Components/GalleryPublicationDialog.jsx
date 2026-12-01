import axios from 'axios';
import {router} from '@inertiajs/react';
import {useRef, useState} from 'react';
import Modal from '@/Components/Modal.jsx';

export default function GalleryPublicationDialog({config, getSnapshot, onClose, onPublished}) {
    const {labels, categories, url, revision} = config;
    const publicationId = useRef(null);
    const [category, setCategory] = useState(revision?.category ?? '');
    const [publicationMode, setPublicationMode] = useState(revision ? 'replace' : '');
    const replacing = publicationMode === 'replace';
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState([]);

    async function submit(event) {
        event.preventDefault();
        if (saving) return;
        const form = new FormData(event.currentTarget);
        setSaving(true);
        setErrors([]);
        try {
            publicationId.current ??= crypto.randomUUID();
            const payload = {
                ...await getSnapshot(),
                publicationId: publicationId.current,
                title: form.get('title'),
                description: form.get('description'),
                category,
                ...(revision ? {publicationMode: form.get('publicationMode')} : {}),
                ...(category === 'new' ? {categoryName: form.get('categoryName')} : {}),
                publishToGallery: form.get('publishToGallery') === 'on',
            };
            const photo = form.get('photo');
            let body = payload;
            if (photo?.name) {
                body = new FormData();
                body.append('photo', photo);
                for (const [key, value] of Object.entries(payload)) {
                    if (value != null) {
                        const field = key === 'drawing' ? JSON.stringify(value) : value;
                        body.append(key, typeof field === 'boolean' ? Number(field) : field);
                    }
                }
            }
            const {data} = await axios.post(url, body, {headers: {Accept: 'application/json'}});
            onPublished(data.workspace);
            onClose();
            router.visit(data.editorUrl);
        } catch (error) {
            const validation = error.response?.data?.errors;
            setErrors(validation ? Object.values(validation).flat() : [labels.error]);
            setSaving(false);
        }
    }

    return (
        <Modal open title={replacing ? labels.save_changes : labels.heading} onClose={onClose} closeDisabled={saving} closeLabel={labels.cancel}>
            <form className="gallery-publication-form" onSubmit={submit}>
                <fieldset disabled={saving}>
                    {revision && <label>{labels.revision_destination}
                        <select name="publicationMode" required value={publicationMode}
                                onChange={event => setPublicationMode(event.target.value)}>
                            <option value="replace">{labels.replace}</option>
                            <option value="new">{labels.publish_new}</option>
                        </select>
                    </label>}
                    <label>{labels.title}<input name="title" defaultValue={revision?.title ?? ''} required maxLength={255} autoFocus /></label>
                    <label>{labels.description}<textarea name="description" defaultValue={revision?.description ?? ''} rows={3} maxLength={5000} /></label>
                    <label>{labels.photo}<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" /></label>
                    <label>{labels.category}
                        <select required value={category} onChange={(event) => setCategory(event.target.value)}>
                            <option value="" disabled>{labels.choose_category}</option>
                            {categories.map(({id, title}) => <option key={id} value={id}>{title}</option>)}
                            <option value="new">{labels.new_category}</option>
                        </select>
                    </label>
                    {category === 'new' && <label>{labels.category_name}
                        <input name="categoryName" required maxLength={255} />
                        <small>{labels.translation_hint}</small>
                    </label>}
                    <label className="gallery-form-checkbox gallery-publication-visibility">
                        <input key={publicationMode} type="checkbox" name="publishToGallery"
                               defaultChecked={replacing ? revision.shared : true} />
                        <span>{labels.publish_to_gallery}</span>
                    </label>
                </fieldset>
                {errors.length > 0 && <ul role="alert">{errors.map((message, index) => <li key={index}>{message}</li>)}</ul>}
                <div className="gallery-publication-actions">
                    <button type="button" onClick={onClose} disabled={saving}>{labels.cancel}</button>
                    <button type="submit" disabled={saving}>
                        {replacing ? (saving ? labels.saving_changes : labels.save_changes) : (saving ? labels.saving : labels.publish)}
                    </button>
                </div>
            </form>
        </Modal>
    );
}
