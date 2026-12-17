<?php

namespace App\Models\Backend;

use App\Models\List\Country;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;

class QueryLog extends Model
{
    use HasFactory;

    protected $fillable = ['content', 'query', 'user_id', 'total_count', 'database_key', 'query_hash', 'actual_count', 'ip_address', 'session_id', 'country_id'];

    /**
     * IP address and session of the current request, stored with every search.
     *
     * @return array{ip_address: string|null, session_id: string|null}
     */
    public static function visitorColumns(): array
    {
        $request = request();

        return [
            'ip_address' => $request->ip(),
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
        ];
    }

    /**
     * The SQL of a search with every value quoted by the database driver, as stored in query_logs.query.
     * The stored text is run again by the result counters and the CSV exports, so a value must never end its quotes.
     * Unlike toRawSql(), booleans stay true/false: PostgreSQL rejects "boolean = 1" in plain SQL text.
     */
    public static function sqlWithBindings(EloquentBuilder|QueryBuilder $query): string
    {
        $base = $query instanceof EloquentBuilder ? $query->toBase() : $query;
        $grammar = $base->getGrammar();
        $dateFormat = $grammar->getDateFormat();

        $bindings = array_map(
            static fn (mixed $value): mixed => $value instanceof DateTimeInterface ? $value->format($dateFormat) : $value,
            $base->getBindings()
        );

        return $grammar->substituteBindingsIntoRawSql($base->toSql(), $bindings);
    }

    /**
     * Whether the user may start a CSV export of this search log: their own search, or any for admin and super_admin.
     * Exports run the stored SQL, so a log written by someone else must never reach an export.
     */
    public static function isExportableBy(int|string $id, User $user, ?string $databaseKey = null): bool
    {
        if (! ctype_digit((string) $id)) {
            return false;
        }

        $log = static::query()->select(['id', 'user_id', 'database_key'])->find((int) $id);

        if ($log === null) {
            return false;
        }

        if ($databaseKey !== null && $log->database_key !== $databaseKey) {
            return false;
        }

        return ($log->user_id !== null && (int) $log->user_id === (int) $user->id) || $user->hasAnyRole(['admin', 'super_admin']);
    }

    /**
     * Get the user that performed the query.
     */
    public function users(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Country of the IP address, filled nightly by searches:resolve-countries.
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /**
     * Get the export downloads associated with this query log.
     */
    public function exportDownloads(): BelongsToMany
    {
        return $this->belongsToMany(ExportDownload::class, 'export_download_query_log');
    }

    /**
     * Get created_at in Europe/Berlin timezone
     */
    public function getCreatedAtAttribute($value)
    {
        return \Carbon\Carbon::parse($value)->timezone('Europe/Berlin')->format('Y-m-d G:i:s');
    }

    /**
     * HTML-escaped, colourised query; the stored text is escaped before our own markup is added.
     */
    public function getFormattedQueryAttribute()
    {

        $formattedQuery = Str::of(e($this->query))
            ->lower() // Convert the entire query to lowercase
            ->replace('select', 'SELECT<br>')
            ->replace('from', '<br>FROM<br>')
            ->replace('inner join', '<br>INNER JOIN<br>')
            ->replace('left join', '<br>LEFT JOIN<br>')
            ->replace(' where ', '<br>WHERE<br>')
            ->replace(' and ', 'AND<br>')
            ->replace(' or ', 'OR<br>')
            ->replace('order by', 'ORDER BY<br>')
            ->replace('group by', 'GROUP BY<br>')
            ->replace(' limit ', 'LIMIT<br>')
            ->replace('&quot;, ', '&quot;,<br>')
            ->replace('*, ', '*,<br>')
            ->replace(' as ', ' AS ')
            ->replace(' on ', ' ON ')
            ->replace(' in ', ' IN ')
            ->replace(' = ', '&nbsp;=&nbsp;')
        // apply tailwind classes
            ->replace('SELECT<br>', '<span class="text-purple-600">SELECT</span><br>')
            ->replace('FROM<br>', '<span class="text-purple-600">FROM</span><br>')
            ->replace('INNER JOIN<br>', '<span class="text-purple-600">INNER JOIN</span><br>')
            ->replace('LEFT JOIN<br>', '<span class="text-purple-600">LEFT JOIN</span><br>')
            ->replace('WHERE<br>', '<span class="text-purple-600">WHERE</span><br>')
            ->replace('AND<br>', '<span class="text-purple-600"> AND</span><br>')
            ->replace('OR<br>', '<span class="text-purple-600"> OR</span><br>')
            ->replace('ORDER BY<br>', '<span class="text-purple-600">ORDER BY</span><br>')
            ->replace('GROUP BY<br>', '<span class="text-purple-600">GROUP BY</span><br>')
            ->replace('LIMIT<br>', '<span class="text-purple-600">LIMIT</span><br>')
            ->replace(' IN ', '<span class="text-teal-600"> IN </span>')
            ->replace(' ON ', '<span class="text-teal-600"> ON </span>')
            ->replace('(', '<span class="text-orange-800">(</span>')
            ->replace(')', '<span class="text-orange-800">)</span>')
            ->toString();
        // $formattedQuery = $this->query;

        return $formattedQuery;
    }
}
