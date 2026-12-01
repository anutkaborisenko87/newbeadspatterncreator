import Icon from "@/Components/Icon.jsx";
import {Link, usePage} from "@inertiajs/react";
import {useSelector} from "react-redux";
import LocaleSettingsProfile from "@/Components/LocaleSettingsProfile.jsx";
import {useWindowSize} from "react-use";

const socialNetworks = {telegram: 'Telegram', facebook: 'Facebook', instagram: 'Instagram'};

const Footer = () => {
    const {nav_menu, locale, footerSocialLinks = {}} = usePage().props;
    const {width} = useWindowSize();
    const {mode} = useSelector((state) => state.themeMode);
    const socials = Object.entries(socialNetworks).filter(([name]) => footerSocialLinks[name]);
    const light = mode === '' || mode === 'positive';
    return (
        <footer className="footer-full">
            <div className='footer mx-full-screen'>
                <div
                    className={'w-1/4 text-footer-text-light-positive dark:text-footer-text-dark-negative negative:text-footer-text-dark-negative'}>
                    <p>Copyright ©</p></div>
                {socials.length > 0 && <div className="flex items-center justify-center mx-auto w-1/2 gap-[0.5em]">
                    {socials.map(([name, label]) => (
                        <a key={name} href={footerSocialLinks[name]} aria-label={label}>
                            <Icon name={name} size="18" color={light ? '#0E0448' : '#B9B1EE'}
                                  background={light ? '#B9B1EE' : '#0E0448'}/>
                        </a>
                    ))}
                </div>}
                {
                    width > 1060 ?
                        <div className="flex items-center justify-items-start mx-auto w-1/2">

                            {
                                nav_menu.map((item, index) => {
                                    return (

                                        <Link
                                            key={item.id}
                                            href={`${locale !== '' ? `/${locale}${item.href}` : item.href}`}
                                            className={`padding-footer-links text-footer-text-light-positive dark:text-footer-text-dark-negative negative:text-footer-text-dark-negative no-underline active:underline ${ index < nav_menu.length - 1 && 'border-r-2' } ${mode === '' || mode === 'positive' ? '#0E0448' : '#B9B1EE'}`}>{item.title}</Link>
                                    )
                                })
                            }
                        </div>
                        : <></>
                }

                <LocaleSettingsProfile classPrefix="footer"/>
            </div>
        </footer>
    );
};

export default Footer;
