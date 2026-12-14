(function ($) {
	"use strict";

	var dashboard = window.paCustomWidgetDashboard || {};
	var messages = dashboard.i18n || {};
	var labels = messages.statusLabels || {};
	var lines = messages.statusLines || {};

	var FILTERS = {
		all: null,
		"needs-attention": ["preview-failed", "update-waiting", "draft"],
		published: ["published", "update-waiting"],
		"turned-off": ["turned-off"],
	};

	var COPIED_RESET_MS = 2000;

	function request(action, values) {
		return $.ajax({
			url: dashboard.ajaxurl,
			method: "POST",
			dataType: "json",
			data: $.extend(
				{
					action: action,
					security: dashboard.nonce,
				},
				values,
			),
		});
	}

	function errorMessage(xhr) {
		return xhr.responseJSON && xhr.responseJSON.data
			? xhr.responseJSON.data.message
			: messages.failed;
	}

	function fillRevisions(text, first, second) {
		return String(text || "")
			.replace("%1$d", first)
			.replace("%2$d", second)
			.replace("%d", first);
	}

	function statusLine($row, status) {
		var test = $row.data("test-revision"),
			published = $row.data("published-revision"),
			inUse =
				"1" === String($row.find(".pa-custom-widget-delete").data("in-use"));

		switch (status) {
			case "turned-off":
				return inUse ? lines.turnedOffInUse : lines.turnedOff;
			case "update-waiting":
				return fillRevisions(lines.updateWaiting, published, test);
			case "published":
				return fillRevisions(lines.published, published);
			case "draft":
				return fillRevisions(lines.draft, test);
			default:
				return fillRevisions(lines.previewFailed, test);
		}
	}

	function setRowStatus($row, status) {
		$row.attr("data-status", status);
		$row.find(".pa-cw-pill").text(labels[status] || "");
		$row.find(".pa-cw-status-line").text(statusLine($row, status));
	}

	function rowMatches(row, filter) {
		return (
			!FILTERS[filter] ||
			-1 !== FILTERS[filter].indexOf(row.getAttribute("data-status"))
		);
	}

	function refreshList() {
		var $rows = $(".pa-cw-row"),
			filter = $(".pa-cw-filter[aria-pressed='true']").data("filter") || "all",
			visible = 0;

		$(".pa-cw-filter").each(function () {
			var key = $(this).data("filter");

			$(this)
				.find(".pa-cw-filter-count")
				.text(
					$rows.filter(function () {
						return rowMatches(this, key);
					}).length,
				);
		});

		$rows.each(function () {
			this.hidden = !rowMatches(this, filter);
			visible += this.hidden ? 0 : 1;
		});

		$(".pa-cw-filter-empty").prop(
			"hidden",
			0 !== visible || 0 === $rows.length,
		);
	}

	function showEmptyState() {
		$(".pa-cw-filters, .pa-cw-list, .pa-cw-filter-empty").remove();
		$(".pa-cw-empty").prop("hidden", false);
	}

	function selectFilter(filter) {
		$(".pa-cw-filter").attr("aria-pressed", "false");
		$(".pa-cw-filter[data-filter='" + filter + "']").attr(
			"aria-pressed",
			"true",
		);
		refreshList();
	}

	$(document).on("change", ".pa-custom-widget-toggle", function () {
		var $toggle = $(this),
			$row = $toggle.closest(".pa-cw-row"),
			enabled = $toggle.is(":checked"),
			previous = !enabled;

		$toggle.prop("disabled", true);

		request("pa_custom_widget_toggle", {
			widget_id: $row.data("widget-id"),
			enabled: enabled ? "1" : "0",
		})
			.done(function (response) {
				if (!response || !response.success) {
					$toggle.prop("checked", previous);
					Swal.fire(
						messages.failed,
						response && response.data ? response.data.message : "",
						"error",
					);
					return;
				}

				if ("preview-failed" !== $row.attr("data-status")) {
					setRowStatus(
						$row,
						enabled ? $row.attr("data-status-on") : "turned-off",
					);
					refreshList();
				}
			})
			.fail(function (xhr) {
				$toggle.prop("checked", previous);
				Swal.fire(messages.failed, errorMessage(xhr) || "", "error");
			})
			.always(function () {
				$toggle.prop("disabled", false);
			});
	});

	$(document).on("click", ".pa-custom-widget-delete", function () {
		var $button = $(this),
			$row = $button.closest(".pa-cw-row"),
			inUse = "1" === String($button.data("in-use"));

		Swal.fire({
			type: "warning",
			title: messages.deleteTitle,
			text: inUse ? messages.deleteInUseText : messages.deleteText,
			showCancelButton: true,
			confirmButtonText: messages.deleteConfirm,
			cancelButtonText: messages.cancel,
			focusCancel: true,
		}).then(function (result) {
			if (!result.value) {
				return;
			}

			$button.prop("disabled", true);
			Swal.fire({
				title: messages.deleting,
				allowOutsideClick: false,
				allowEscapeKey: false,
				onBeforeOpen: function () {
					Swal.showLoading();
				},
			});

			request("pa_custom_widget_delete", {
				widget_id: $row.data("widget-id"),
			})
				.done(function (response) {
					if (!response || !response.success) {
						Swal.fire(
							messages.failed,
							response && response.data ? response.data.message : "",
							"error",
						);
						$button.prop("disabled", false);
						return;
					}

					$row.remove();

					if (0 === $(".pa-cw-row").length) {
						showEmptyState();
					} else {
						refreshList();
					}

					Swal.fire(messages.deleted, "", "success");
				})
				.fail(function (xhr) {
					Swal.fire(messages.failed, errorMessage(xhr) || "", "error");
					$button.prop("disabled", false);
				});
		});
	});

	$(document).on("click", ".pa-cw-filter", function () {
		selectFilter($(this).data("filter"));
	});

	$(document).on("click", ".pa-cw-show-all", function () {
		selectFilter("all");
	});

	function copyText(text, source) {
		if (navigator.clipboard && window.isSecureContext) {
			return navigator.clipboard.writeText(text);
		}

		// navigator.clipboard is missing on non-HTTPS admin URLs.
		var range = document.createRange(),
			selection = window.getSelection();

		range.selectNodeContents(source);
		selection.removeAllRanges();
		selection.addRange(range);
		document.execCommand("copy");
		selection.removeAllRanges();

		return $.Deferred().resolve().promise();
	}

	$(document).on("click", ".pa-cw-copy-error", function () {
		var $button = $(this),
			source = $button.closest(".pa-cw-error").find(".pa-cw-error-text")[0],
			original = $button.data("label") || $button.text();

		$button.data("label", original);

		Promise.resolve(copyText(source.textContent, source)).then(function () {
			$button.text(messages.copied);
			clearTimeout($button.data("timer"));
			$button.data(
				"timer",
				setTimeout(function () {
					$button.text(original);
				}, COPIED_RESET_MS),
			);
		});
	});
})(jQuery);
