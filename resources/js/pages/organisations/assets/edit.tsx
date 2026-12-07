import { AssetDetails } from '@/components/content/asset-details';
import { Modal } from '@inertiaui/modal-react';

export default function EditAsset({
    asset,
    organisation,
    container,
}: {
    asset: Modules.Content.Data.AssetData;
    organisation: string;
    container: string;
}) {
    return (
        <Modal
            title="Bildangaben"
            description="Gelten überall, wo das Bild verwendet wird."
            scroll="inside"
        >
            {({ resolve, close }) => (
                <AssetDetails
                    asset={asset}
                    organisation={organisation}
                    container={container}
                    onSaved={(saved) => void resolve(saved)}
                    onClose={() => void close()}
                />
            )}
        </Modal>
    );
}
