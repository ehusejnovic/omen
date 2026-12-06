import { Form } from "@inertiajs/react";
import GridTradeImportController from "@/actions/App/Http/Controllers/GridTradeImportController";
import InputError from "@/components/input-error";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";

export default function GridTradeImportDialog({
    open,
    onOpenChange,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Import Binance bot history</DialogTitle>
                    <DialogDescription>
                        In Binance, open Trading Bots → History and export the
                        order history as CSV. Upload it without renaming it,
                        because the file name tells which time zone it uses.
                    </DialogDescription>
                </DialogHeader>

                <Form
                    {...GridTradeImportController.form()}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    onSuccess={() => onOpenChange(false)}
                    className="space-y-6"
                >
                    {({ processing, progress, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="import_file">CSV file</Label>
                                <Input
                                    id="import_file"
                                    name="file"
                                    type="file"
                                    accept=".csv,text/csv"
                                    required
                                />
                                <InputError message={errors.file} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="import_leverage">
                                    Leverage of new bots
                                </Label>
                                <Input
                                    id="import_leverage"
                                    name="leverage"
                                    type="number"
                                    min={1}
                                    max={125}
                                    step={1}
                                    defaultValue={5}
                                    required
                                />
                                <p className="text-sm text-muted-foreground">
                                    The export has no margin or leverage. Bots
                                    not yet in the journal get this leverage and
                                    a margin estimated from the grid size, which
                                    you can correct afterwards.
                                </p>
                                <InputError message={errors.leverage} />
                            </div>

                            <p className="text-sm text-muted-foreground">
                                Uploading the same or an overlapping export
                                again won't create duplicates. Bots already in
                                the journal keep what you entered and gain the
                                Binance figures (fills, fees, close price), and
                                bots that never filled are skipped.
                            </p>

                            {progress && (
                                <progress
                                    value={progress.percentage}
                                    max="100"
                                    className="w-full"
                                />
                            )}

                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="ghost">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {processing ? "Importing…" : "Import"}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
