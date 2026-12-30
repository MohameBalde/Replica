<?php

namespace App\Support;

use App\Exceptions\UnreadableSheet;
use App\Models\Store;
use DateTimeInterface;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Options as ReaderOptions;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Options as WriterOptions;
use OpenSpout\Writer\XLSX\Writer;
use Throwable;
use ZipArchive;

/**
 * La liste de produits d'un commerçant : lue dans un fichier Excel ou CSV, ou collée
 * depuis WhatsApp ; et écrite en Excel (modèle vide, ou ses produits actuels).
 *
 * Une ligne = un produit, ou un choix (taille, couleur) du produit. Tout reste du texte
 * ici : c'est ProductImport qui vérifie et enregistre.
 */
class ProductSheet
{
    public const MAX_ROWS = 500;

    public const MAX_KB = 4096;

    public const COLUMNS = ['Nom', 'Prix', 'Stock', 'Choix', 'Catégorie', 'Description'];

    /** Sans ligne de titres : l'ordre du modèle. */
    private const DEFAULT_MAP = ['name' => 0, 'price' => 1, 'stock' => 2, 'choice' => [3], 'category' => 4, 'description' => 5];

    private const TITLES = [
        'name' => ['nom', 'nom du produit', 'nom produit', 'produit', 'produits', 'article', 'articles', 'designation', 'libelle', 'name', 'product'],
        'price' => ['prix', 'prix de vente', 'prix unitaire', 'prix gnf', 'tarif', 'montant', 'pu', 'price'],
        'stock' => ['stock', 'en stock', 'quantite', 'quantite en stock', 'qte', 'qty', 'quantity', 'nombre'],
        'choice' => ['choix', 'taille', 'tailles', 'pointure', 'pointures', 'couleur', 'couleurs', 'variante', 'option', 'size', 'color'],
        'category' => ['categorie', 'categories', 'rayon', 'category'],
        'description' => ['description', 'details', 'detail'],
    ];

    /** Un texte très long ou un fichier piégé ne doit pas remplir la mémoire : rien n'est gardé au-delà. */
    private const MAX_CELL = 2100;

    private const MAX_UNZIPPED = 40 * 1024 * 1024;

    /** @return list<array{line:int, name:string, price:string, stock:string, choice:string, category:string, description:string}> */
    public static function fromFile(string $path): array
    {
        $start = (string) file_get_contents($path, length: 8);
        if (str_starts_with($start, "PK\x03\x04")) {
            return self::rows(self::readExcel($path));
        }
        if (str_starts_with($start, "\xD0\xCF\x11\xE0")) {
            throw new UnreadableSheet('C\'est un ancien fichier Excel (.xls). Ouvrez-le et enregistrez-le en .xlsx, puis réessayez.');
        }

        return self::rows(self::readCsv(self::utf8((string) file_get_contents($path))));
    }

    /** Liste collée : « Nom ; prix ; stock », des cellules copiées d'un tableur, ou « Baskets - 350 000 GNF ». */
    public static function fromText(string $text): array
    {
        $text = self::utf8($text);
        if (preg_match('/[;\t|]/', $text)) {
            return self::rows(self::readCsv($text));
        }

        $rows = [];
        foreach (preg_split('/\R/u', $text) as $i => $line) {
            // Puce ou numéro de liste, et étoiles du gras WhatsApp.
            $line = trim(preg_replace('/^\s*(?:[-–—•*▪➡✅]+\s+|\d{1,3}[.)]\s+)/u', '', str_replace('*', '', $line)));
            if ($line === '') {
                continue;
            }
            // Le séparateur est obligatoire : dans « iPhone 13 250 000 », on ne peut pas deviner où commence le prix.
            $rows[$i + 1] = preg_match('/^(.+?)\s*(?:\s[-–—]\s*|[:=,]\s*)(\d[\d\s.,\x{A0}\x{202F}]*(?:\s*[a-zé ]{1,20})?)\.?$/iu', $line, $m)
                ? [$m[1], $m[2]]
                : [$line];
        }

        return self::rows($rows, needsPrice: false);
    }

    /** Montant en GNF écrit à la main : « 350 000 », « 350.000 GNF », « 350000.00 ». Null si ce n'est pas un nombre clair. */
    public static function number(string $value): ?int
    {
        $v = preg_replace('/[\s\x{A0}\x{202F}\']+/u', ' ', trim($value));
        $v = trim(preg_replace('/\s*(?:gnf|fg|f|fcfa|francs?(?: guin[ée]ens?)?|pi[èe]ces?|pcs|paires?)\.?$/iu', '', $v));
        $v = preg_replace('/[.,]00?$/', '', $v); // centimes ajoutés par le tableur
        if (preg_match('/^\d{1,3}([ .,])\d{3}(?:\1\d{3})*$/', $v)) {
            $v = preg_replace('/\D/', '', $v);
        }

        return preg_match('/^\d{1,11}$/', $v) ? (int) $v : null;
    }

    /** @param  iterable<int, list<string>>  $grid  numéro de ligne => cellules */
    private static function rows(iterable $grid, bool $needsPrice = true): array
    {
        $map = null;
        $head = []; // premières lignes, en attendant de trouver les titres
        $rows = [];
        $add = function (int $line, array $cells) use (&$rows, &$map) {
            $cell = fn (?int $i) => $i === null ? '' : ($cells[$i] ?? '');
            $row = ['line' => $line];
            foreach (['name', 'price', 'stock', 'category'] as $field) {
                $row[$field] = (string) Str::squish($cell($map[$field] ?? null));
            }
            // « Taille » et « Couleur » dans deux colonnes : un seul choix « 42 / Noir ».
            $row['choice'] = collect($map['choice'] ?? [])->map(fn ($i) => (string) Str::squish($cell($i)))->filter(fn ($c) => $c !== '')->implode(' / ');
            $row['description'] = trim($cell($map['description'] ?? null));
            if (count($rows) >= self::MAX_ROWS) {
                throw new UnreadableSheet('Votre liste a plus de '.self::MAX_ROWS.' lignes. Coupez-la en plusieurs fichiers.');
            }
            $rows[] = $row;
        };

        foreach ($grid as $line => $cells) {
            $cells = array_map(fn ($c) => mb_substr((string) $c, 0, self::MAX_CELL), array_slice(array_values($cells), 0, 40));
            if (trim(implode('', $cells)) === '') {
                continue;
            }
            if ($map === null) {
                $map = self::titles($cells);
                if ($map === null && count($head) < 9) {
                    $head[$line] = $cells;
                } elseif ($map === null) {
                    $map = self::DEFAULT_MAP;
                    foreach ([...array_map(null, array_keys($head), $head), [$line, $cells]] as [$l, $c]) {
                        $add($l, $c);
                    }
                    $head = [];
                } else {
                    $head = []; // ce qui est au-dessus des titres (nom de la boutique, date…) n'est pas un produit
                }

                continue;
            }
            $add($line, $cells);
        }
        if ($map === null) {
            $map = self::DEFAULT_MAP;
            foreach ($head as $l => $c) {
                $add($l, $c);
            }
            $head = [];
        }

        if ($rows === []) {
            throw new UnreadableSheet('Cette liste est vide.');
        }
        // Pas de titres reconnus et aucun prix en 2e colonne : on ne devine pas.
        if ($needsPrice && collect($rows)->every(fn ($r) => self::number($r['price']) === null && self::number($r['stock']) === null)) {
            throw new UnreadableSheet('Je ne trouve pas les colonnes « Nom » et « Prix ». Mettez ces titres sur la première ligne, ou partez du modèle.');
        }

        return $rows;
    }

    /** Colonnes reconnues sur une ligne de titres, ou null si ce n'en est pas une. */
    private static function titles(array $cells): ?array
    {
        $map = [];
        foreach ($cells as $i => $cell) {
            // « Prix (GNF) », « PRIX : » et « prix » : même titre.
            $title = trim(preg_replace('/[^a-z0-9]+/', ' ', preg_replace('/\(.*?\)/', '', Str::lower(Str::ascii(mb_substr((string) $cell, 0, 60))))));
            foreach (self::TITLES as $field => $names) {
                if (! in_array($title, $names, true)) {
                    continue;
                }
                if ($field === 'choice') {
                    $map['choice'][] = $i;
                } else {
                    $map[$field] ??= $i;
                }
            }
        }

        return isset($map['name']) && (isset($map['price']) || isset($map['stock'])) ? $map : null;
    }

    private static function utf8(string $text): string
    {
        if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
            $text = mb_convert_encoding(substr($text, 2), 'UTF-8', $text[0] === "\xFF" ? 'UTF-16LE' : 'UTF-16BE');
        }
        if (str_contains($text, "\0")) {
            throw new UnreadableSheet('Ce fichier n\'est pas une liste. Choisissez un fichier Excel (.xlsx) ou CSV.');
        }
        $text = str_starts_with($text, "\u{FEFF}") ? substr($text, 3) : $text;

        // Excel en français enregistre encore ses CSV en Windows-1252.
        return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }

    /** @return iterable<int, list<string>> */
    private static function readCsv(string $text): iterable
    {
        $sample = array_slice(preg_split('/\R/', $text, 21), 0, 20);
        $candidates = collect(["\t", ';', '|', ',']);
        // Le bon séparateur est celui qui fait apparaître les titres. Sans titres : le plus fréquent, et la
        // virgule seulement s'il n'y a rien d'autre (« 350,000 »).
        $delimiter = $candidates->first(fn ($d) => collect($sample)->contains(fn ($l) => self::titles(str_getcsv($l, $d, '"', '')) !== null))
            ?? $candidates->reject(fn ($d) => $d === ',')->mapWithKeys(fn ($d) => [$d => substr_count(implode("\n", $sample), $d)])->filter()->sortDesc()->keys()->first()
            ?? ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, str_replace(["\r\n", "\r"], "\n", $text));
        rewind($handle);
        for ($line = 1; ($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false; $line++) {
            yield $line => array_map(fn ($c) => (string) $c, $cells);
        }
        fclose($handle);
    }

    /** Première feuille du classeur. Lue tout de suite : le fichier envoyé disparaît à la fin de la requête. */
    private static function readExcel(string $path): array
    {
        $zip = new ZipArchive;
        $size = 0;
        if ($zip->open($path, ZipArchive::RDONLY) === true) {
            // Un classeur a quelques dizaines d'éléments : au-delà de 2 000, on n'ouvre pas.
            $size = $zip->numFiles > 2000 ? PHP_INT_MAX : 0;
            for ($i = 0; $size <= self::MAX_UNZIPPED && $i < $zip->numFiles; $i++) {
                $size += $zip->statIndex($i)['size'] ?? 0;
            }
            $zip->close();
        }
        if ($size > self::MAX_UNZIPPED) {
            throw new UnreadableSheet('Ce fichier est trop gros. Gardez seulement la feuille des produits, sans images.');
        }

        $options = new ReaderOptions;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true; // pour que « ligne 12 » soit bien la ligne 12 d'Excel
        $reader = new Reader($options);
        $grid = [];
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                $empty = 0;
                foreach ($sheet->getRowIterator() as $line => $row) {
                    $cells = array_map(self::text(...), $row->getCells());
                    $empty = trim(implode('', $cells)) === '' ? $empty + 1 : 0;
                    if ($empty > 200 || count($grid) > self::MAX_ROWS + 10) {
                        break;
                    }
                    if ($empty === 0) {
                        $grid[$line] = $cells;
                    }
                }
                break;
            }
        } catch (Throwable $e) {
            throw new UnreadableSheet('Ce fichier ne s\'ouvre pas. Enregistrez votre liste en Excel (.xlsx) ou en CSV, puis réessayez.', previous: $e);
        } finally {
            $reader->close();
        }

        return $grid;
    }

    private static function text(Cell $cell): string
    {
        // Un simple texte qui commence par « = » arrive aussi comme une formule, sans résultat : on garde le texte.
        $value = $cell instanceof FormulaCell ? $cell->getComputedValue() ?? $cell->getValue() : $cell->getValue();

        return match (true) {
            is_float($value) => floor($value) === $value && abs($value) < 1e15 ? number_format($value, 0, '', '') : (string) $value,
            $value instanceof DateTimeInterface => $value->format('d/m/Y'),
            is_string($value), is_int($value) => (string) $value,
            default => '',
        };
    }

    /**
     * Fichier Excel : le modèle vide ($store null), ou tous les produits de la boutique,
     * à renvoyer tel quel après avoir changé les prix ou le stock.
     */
    public static function write(string $path, ?Store $store): void
    {
        $options = new WriterOptions;
        foreach ([32, 14, 10, 18, 20, 50] as $i => $width) {
            $options->setColumnWidth($width, $i + 1);
        }
        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Produits');
        $bold = (new Style)->setFontBold();
        $writer->addRow(self::row(self::COLUMNS, $bold));

        if ($store) {
            $products = $store->products()->with('variants', 'category')->orderBy('position')->orderByDesc('id');
            foreach ($products->get() as $product) {
                foreach ($product->variants as $variant) {
                    $writer->addRow(self::row([
                        $product->name, $variant->price, $variant->stock, $variant->name === 'Standard' ? '' : $variant->name,
                        $product->category?->name, $variant->is($product->variants->first()) ? $product->description : '',
                    ]));
                }
            }
        } else {
            // Exemples sur une autre feuille : seule la première est lue, ils ne deviennent jamais des produits.
            $writer->addNewSheetAndMakeItCurrent()->setName('Exemple');
            foreach ([self::COLUMNS, ['Sac en wax', 180000, 8, '', 'Sacs', 'Fait main, doublure en coton'],
                ['Baskets blanches', 350000, 3, '41', 'Chaussures', ''], ['Baskets blanches', 350000, 5, '42', 'Chaussures', '']] as $i => $cells) {
                $writer->addRow(self::row($cells, $i === 0 ? $bold : null));
            }
            $writer->setCurrentSheet($writer->getSheets()[0]);
        }
        $writer->close();
    }

    /** Texte écrit comme texte : un nom qui commence par « = » ne devient jamais une formule. */
    private static function row(array $cells, ?Style $style = null): Row
    {
        return new Row(array_map(fn ($c) => is_int($c) ? new NumericCell($c, $style) : new StringCell((string) $c, $style), $cells));
    }

    /** « Baskets  Blanches » et « baskets blanches » : le même produit. */
    public static function key(string $name): string
    {
        return Str::lower((string) Str::squish($name));
    }
}
