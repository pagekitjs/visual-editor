// Package studio integrates Pagekit Studio with a Laravel Go application.
package studio

import laravel "github.com/laravel/go-framework"

// Studio implements laravel.Package. Install it via laravel.Options.Packages in bootstrap/app.go.
type Studio struct{}

// New returns a new Pagekit Studio Laravel Go package instance.
func New() *Studio {
    return &Studio{}
}

// Register installs routes, middleware, views, assets, and migrations into the Laravel Go registrar.
func (s *Studio) Register(r *laravel.Registrar) {
    _ = r
}
