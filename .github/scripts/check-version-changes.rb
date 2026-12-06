# frozen_string_literal: true

# Fails when a breaking change to the festival API document is not covered by a new
# Moers-Version.
#
# Usage: ruby check-version-changes.rb BASE_DOCUMENT REVISED_DOCUMENT OASDIFF_FINDINGS_JSON
#
# The findings come from `oasdiff breaking BASE REVISED --format json`. A finding of level WARN
# or ERR is covered when the revised operation it names lists, in `x-moers-version-changes`
# (written by App\Api\OpenApi\ApplyApiVersions from config/api.php), a change of a version newer
# than the base document's info.version: that VersionChange keeps the old shape for apps pinned
# to an older version. A finding about a removed operation, or one that names no operation, can
# never be covered. oasdiff reports no finding when an operation is removed after it was marked
# `deprecated: true` (and its sunset date, if it has one, has passed): deprecate an operation in
# one release and remove it in a later one.

require 'date'
require 'json'
require 'yaml'

WARN = 2

base_path, revision_path, findings_path = ARGV
abort 'Usage: check-version-changes.rb BASE REVISED FINDINGS_JSON' if findings_path.nil?

base = YAML.safe_load_file(base_path, permitted_classes: [Date])
revision = YAML.safe_load_file(revision_path, permitted_classes: [Date])
findings = JSON.parse(File.read(findings_path).then { |text| text.strip.empty? ? '[]' : text })
base_version = base.dig('info', 'version').to_s

uncovered = findings.select { |finding| finding['level'].to_i >= WARN }.reject do |finding|
  operation = revision.dig('paths', finding['path'].to_s, finding['operation'].to_s.downcase)
  next false unless operation.is_a?(Hash)

  Array(operation['x-moers-version-changes']).any? do |change|
    change.is_a?(Hash) && change['version'].to_s > base_version
  end
end

if uncovered.empty?
  puts "No breaking change without a version newer than #{base_version}."
  exit 0
end

puts "Breaking changes without a VersionChange of a version newer than #{base_version}:"
uncovered.each do |finding|
  operation = [finding['operation'], finding['path']].compact.join(' ')
  operation = finding['section'].to_s if operation.empty?
  puts "- #{operation} (#{finding['operationId'] || 'no operation'}): #{finding['text']} [#{finding['id']}]"
end
puts
puts 'Add a dated version to config/api.php with a VersionChange whose routes() name the affected'
puts 'operations (php artisan make:api-version-change), then regenerate openapi-festival.yml.'
exit 1
