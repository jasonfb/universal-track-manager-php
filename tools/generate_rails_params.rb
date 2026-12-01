# Records how Rails and the gem read campaign parameters, for the PHP tests.
#   rvm 3.4.7 do ruby tools/generate_rails_params.rb
%w[railties actionpack activesupport].each { |name| gem name, "8.1.3" }
require "action_controller/railtie"
require "digest"
require "json"

Encoding.default_external = Encoding.default_internal = Encoding::UTF_8

COLUMNS = %w[utm_source utm_medium utm_campaign gclid]

def observe(query, body = nil)
  options = { "QUERY_STRING" => query.b }
  options.merge!(method: "POST", input: body.b, "CONTENT_TYPE" => "application/x-www-form-urlencoded") if body
  request = ActionDispatch::Request.new(Rack::MockRequest.env_for("/", options))
  params = ActionController::Parameters.new(request.parameters)
  permitted = params.permit(*COLUMNS.map(&:to_sym)).to_h.to_h
  stored = permitted.except("gclid")
  # gen_campaign_key, verbatim from the gem
  sha = Digest::SHA1.hexdigest(stored.keys.map{|k| k.downcase()}.sort.map{|k| {"#{k}":  stored[k]}}.to_s)
  { query: query, body: body, params: permitted, sha1: sha,
    any: permitted.values.any?(&:present?), click_id: permitted["gclid"].present? }
rescue StandardError => e
  { query: query, body: body, rejected: e.class.name }
end

edge = [
  "", "utm_source=a&utm_source=b", "utm_source", "utm_source=", "utm_source=a+b%20c", "utm%5Fsource=x",
  "utm_source[]=x", "utm_source[a]=x", "utm_source=x&utm_source[]=y", "utm_source[]=y&utm_source=x",
  "utm_source&utm_source[]=y", "utm_source=x&utm_source[=y", "utm_source=x&utm_source[a=y",
  "[utm_source]=x", "utm_source]=x", "utm_source[]x=1", "utm.source=x", "utm source=x", " utm_source=x",
  "a=1& utm_source=x", "+utm_source=x", "UTM_SOURCE=x", "a=1;utm_source=x", "utm_source=x;utm_medium=y",
  "&&utm_source=x&&", "=x&utm_source=y", "utm_source=a=b", "utm_source%5B%5D=x", "utm_source=1&utm_source",
  "gclid=abc", "gclid=", "gclid", "gclid=%20&utm_source=%C2%A0", "utm_source=%2B&utm_medium=%26%3D",
  "utm_source=é", "utm_source=%C3%A9", "utm_source=%23%7Bx%7D", "utm_source=%zz", "utm_source=%FF&utm_medium=ok",
]

srand(7)
names = ["utm_source", "utm_medium", "utm_campaign", "gclid", "utm%5Fsource", "other", "utm.source"]
prefixes = [""] * 8 + [" ", "+", "[", "]"]
suffixes = [""] * 14 + ["[", "]", "[]", "[a]", "[a", "%5B%5D", "[][b]", "[a][]", "[]]", "[[", "[]x", " "]
values = [nil, "", "a", "b", "%20", "+", "%C3%A9", "é", "a=b", "%00", ";", "%23%24", "%E3%80%80", "%C2%85",
          "%E2%80%8B", "%22%5C", "%0A"] * 5 + ["100%", "%zz", "%FF"]
joins = ["&"] * 10 + ["& ", "&&", ";"]
build = lambda do
  Array.new(rand(1..5)) { v = values.sample; "#{prefixes.sample}#{names.sample}#{suffixes.sample}#{v && "=#{v}"}" }
    .reduce { |a, b| "#{a}#{joins.sample}#{b}" }
end

cases = edge.map { |q| observe(q) }
cases += Array.new(8_000) { observe(build.call) }
cases += Array.new(1_000) { observe(rand(3).zero? ? "" : build.call, build.call) }

blank = (0..0x10FFFF).reject { |c| c.between?(0xD800, 0xDFFF) }.select { |c| c.chr(Encoding::UTF_8).blank? }

File.write(File.expand_path("../tests/fixtures/rails-params.json", __dir__),
           JSON.generate(rails: Rails.version, ruby: RUBY_VERSION, columns: COLUMNS, blank: blank, cases: cases))
puts "Rails #{Rails.version}: #{cases.size} cases, #{cases.count { |c| c[:rejected] }} rejected by Rails"
