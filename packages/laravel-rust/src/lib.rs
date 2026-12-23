//! Laravel Rust integration crate for Pagekit Studio.

/// Service provider stub for registering Pagekit Studio with a `laravel-rust` application.
pub struct StudioServiceProvider;

impl StudioServiceProvider {
    pub fn new() -> Self {
        Self
    }
}

impl Default for StudioServiceProvider {
    fn default() -> Self {
        Self::new()
    }
}
