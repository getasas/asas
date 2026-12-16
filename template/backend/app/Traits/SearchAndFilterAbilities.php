<?php

namespace App\Traits;

trait SearchAndFilterAbilities
{
    public function scopeSearch($query, $search): void
    {
        $searchable           = $this->searchableFields     ?? [];
        $translatedAttributes = $this->translatedAttributes ?? [];

        if (! empty($search)) {
            $term = '%'.escape_like((string) $search).'%';
            $query->where(function ($query) use ($term, $searchable, $translatedAttributes) {
                foreach ($searchable as $field) {
                    if (in_array($field, $translatedAttributes)) {
                        $query->orWhereHas('translations', function ($translations) use ($field, $term) {
                            $wrapped = $translations->getQuery()->grammar->wrap($field);
                            $translations->whereRaw("{$wrapped} LIKE ? ESCAPE '!'", [$term]);
                        });
                    } else {
                        $wrapped = $query->getQuery()->grammar->wrap($field);
                        $query->orWhereRaw("{$wrapped} LIKE ? ESCAPE '!'", [$term]);
                    }
                }
            });
        }
    }

    public function scopeFilter($query, $filters): void
    {
        if (is_array($filters)) {
            foreach ($filters as $filter => $value) {
                if (in_array($filter, $this->searchableFields)) {
                    if (in_array($filter, $this->getDates() ?? [])) {
                        $query->whereDate($filter, $value);
                    } elseif (method_exists($this, 'scope'.ucfirst($filter))) {
                        $query->{$filter}($value);
                    } else {
                        $query->where($filter, $value);
                    }
                }
            }
        }
    }
}
